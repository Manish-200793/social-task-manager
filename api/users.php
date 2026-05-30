<?php
/**
 * Users Management REST API Endpoint
 */

require_once __DIR__ . '/../config.php';

require_login(); // Ensure user is logged in
$action = $_GET['action'] ?? '';
$db = get_db();
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

// Fetch groups overseen by this user if they are a SPOC
$overseen_groups = [];
if ($user_role === 'spoc') {
    $stmt = $db->prepare("SELECT id FROM groups WHERE spoc_id = :spoc_id");
    $stmt->execute([':spoc_id' => $user_id]);
    $overseen_groups = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

switch ($action) {

    // 1. List Users
    case 'list':
        $query = "
            SELECT u.id, u.email, u.name, u.role, u.group_id, u.status, u.created_at,
                   g.name as group_name
            FROM users u
            LEFT JOIN groups g ON u.group_id = g.id
        ";
        
        $params = [];
        $where_clauses = [];

        // Apply role restrictions
        if ($user_role === 'spoc') {
            // SPOC can see users in their overseen group OR themselves
            if (!empty($overseen_groups)) {
                $group_placeholders = implode(',', array_map(function($i) { return ":grp_$i"; }, array_keys($overseen_groups)));
                $where_clauses[] = "(u.group_id IN ($group_placeholders) OR u.id = :my_id)";
                foreach ($overseen_groups as $index => $g_id) {
                    $params[":grp_$index"] = $g_id;
                }
                $params[':my_id'] = $user_id;
            } else {
                $where_clauses[] = "u.id = :my_id";
                $params[':my_id'] = $user_id;
            }
        } elseif ($user_role === 'member') {
            // Members can see people in their same group (teammates)
            $my_group_id = $_SESSION['group_id'];
            if ($my_group_id) {
                $where_clauses[] = "u.group_id = :group_id";
                $params[':group_id'] = $my_group_id;
            } else {
                $where_clauses[] = "u.id = :my_id";
                $params[':my_id'] = $user_id;
            }
        }
        // Admins see everyone

        if (!empty($_GET['role'])) {
            $where_clauses[] = "u.role = :role";
            $params[':role'] = $_GET['role'];
        }
        if (!empty($_GET['group_id'])) {
            $where_clauses[] = "u.group_id = :filter_group_id";
            $params[':filter_group_id'] = (int)$_GET['group_id'];
        }

        if (!empty($where_clauses)) {
            $query .= " WHERE " . implode(" AND ", $where_clauses);
        }

        $query .= " ORDER BY u.role ASC, u.name ASC";
        
        $stmt = $db->prepare($query);
        $stmt->execute($params);
        $users = $stmt->fetchAll();

        // Convert types appropriately for JSON
        foreach ($users as &$user) {
            $user['id'] = (int)$user['id'];
            $user['group_id'] = $user['group_id'] ? (int)$user['group_id'] : null;
        }

        send_json($users);
        break;

    // 2. Create User Direct (Admin only, bypasses OTP)
    case 'create':
        require_role('admin');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $email = trim($data['email'] ?? '');
        $name = trim($data['name'] ?? '');
        $password = $data['password'] ?? '';
        $role = trim($data['role'] ?? 'member');
        $group_id = !empty($data['group_id']) ? (int)$data['group_id'] : null;

        if (empty($email) || empty($name) || empty($password) || empty($role)) {
            send_json(['error' => 'Email, Name, Password, and Role are required'], 400);
        }

        $allowed_roles = ['admin', 'spoc', 'member'];
        if (!in_array($role, $allowed_roles)) {
            send_json(['error' => 'Invalid role'], 400);
        }

        // Verify duplicate email
        $stmt = $db->prepare("SELECT id FROM users WHERE email = :email");
        $stmt->execute([':email' => $email]);
        if ($stmt->fetch()) {
            send_json(['error' => 'Email is already registered'], 400);
        }

        // Create User
        $password_hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $db->prepare("
            INSERT INTO users (email, password_hash, name, role, group_id, status) 
            VALUES (:email, :password_hash, :name, :role, :group_id, 'active')
        ");
        $stmt->execute([
            ':email' => $email,
            ':password_hash' => $password_hash,
            ':name' => $name,
            ':role' => $role,
            ':group_id' => $group_id
        ]);
        
        $new_user_id = $db->lastInsertId();

        // If the created role is SPOC and a group was assigned, update the group's spoc_id
        if ($role === 'spoc' && $group_id) {
            $stmt = $db->prepare("UPDATE groups SET spoc_id = :spoc_id WHERE id = :group_id");
            $stmt->execute([
                ':spoc_id' => $new_user_id,
                ':group_id' => $group_id
            ]);
        }

        send_json(['message' => 'User created successfully', 'user_id' => (int)$new_user_id]);
        break;

    // 3. Update User details (Admin only)
    case 'update':
        require_role('admin');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $id = (int)($data['id'] ?? 0);
        $email = trim($data['email'] ?? '');
        $name = trim($data['name'] ?? '');
        $role = trim($data['role'] ?? '');
        $group_id = !empty($data['group_id']) ? (int)$data['group_id'] : null;
        $status = trim($data['status'] ?? 'active');

        if (empty($id) || empty($email) || empty($name) || empty($role)) {
            send_json(['error' => 'ID, Email, Name, and Role are required'], 400);
        }

        // Fetch existing user to compare roles/groups
        $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $old_user = $stmt->fetch();
        if (!$old_user) {
            send_json(['error' => 'User not found'], 404);
        }

        // Verify duplicate email on other users
        $stmt = $db->prepare("SELECT id FROM users WHERE email = :email AND id != :id");
        $stmt->execute([':email' => $email, ':id' => $id]);
        if ($stmt->fetch()) {
            send_json(['error' => 'Email is already taken by another user'], 400);
        }

        // Start a transaction if both SQLite/MySQL supports it (standard PDO does)
        $db->beginTransaction();

        try {
            // Update user details
            $query = "
                UPDATE users 
                SET email = :email, name = :name, role = :role, group_id = :group_id, status = :status
            ";
            $params = [
                ':email' => $email,
                ':name' => $name,
                ':role' => $role,
                ':group_id' => $group_id,
                ':status' => $status,
                ':id' => $id
            ];

            // If a new password was provided, update it too
            if (!empty($data['password'])) {
                $query .= ", password_hash = :password_hash";
                $params[':password_hash'] = password_hash($data['password'], PASSWORD_BCRYPT);
            }

            $query .= " WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute($params);

            // Clean up group links:
            // 1. If this user was previously a SPOC of a group, but their role changed or group changed, clear that group's spoc_id
            if ($old_user['role'] === 'spoc' && $old_user['group_id']) {
                if ($role !== 'spoc' || $group_id != $old_user['group_id']) {
                    $stmt = $db->prepare("UPDATE groups SET spoc_id = NULL WHERE id = :group_id AND spoc_id = :user_id");
                    $stmt->execute([':group_id' => $old_user['group_id'], ':user_id' => $id]);
                }
            }

            // 2. If this user is now a SPOC of a group, update that group's spoc_id
            if ($role === 'spoc' && $group_id) {
                // Remove any current SPOC of that group first (or set it)
                $stmt = $db->prepare("UPDATE groups SET spoc_id = :user_id WHERE id = :group_id");
                $stmt->execute([':user_id' => $id, ':group_id' => $group_id]);
            }

            $db->commit();
            send_json(['message' => 'User updated successfully']);

        } catch (Exception $e) {
            $db->rollBack();
            send_json(['error' => 'Update failed: ' . $e->getMessage()], 500);
        }
        break;

    // 4. Suspend / Delete User (Admin only)
    case 'delete':
        require_role('admin');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $id = (int)($data['id'] ?? 0);

        if (empty($id)) {
            send_json(['error' => 'User ID is required'], 400);
        }

        if ($id === $user_id) {
            send_json(['error' => 'You cannot delete your own admin account'], 400);
        }

        // Fetch user
        $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $target_user = $stmt->fetch();
        if (!$target_user) {
            send_json(['error' => 'User not found'], 404);
        }

        $db->beginTransaction();
        try {
            // If they are a SPOC, clear their SPOC associations
            if ($target_user['role'] === 'spoc' && $target_user['group_id']) {
                $stmt = $db->prepare("UPDATE groups SET spoc_id = NULL WHERE id = :group_id AND spoc_id = :user_id");
                $stmt->execute([':group_id' => $target_user['group_id'], ':user_id' => $id]);
            }

            // Perform deletion (or set status to suspended if we wanted soft deletion, but let's delete to clean cascade)
            $stmt = $db->prepare("DELETE FROM users WHERE id = :id");
            $stmt->execute([':id' => $id]);

            $db->commit();
            send_json(['message' => 'User deleted successfully']);
        } catch (Exception $e) {
            $db->rollBack();
            send_json(['error' => 'Delete failed: ' . $e->getMessage()], 500);
        }
        break;

    default:
        send_json(['error' => 'Invalid action endpoint'], 404);
        break;
}
