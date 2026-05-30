<?php
/**
 * Groups / Departments REST API Endpoint
 */

require_once __DIR__ . '/../config.php';

// Session-based access restriction
// Note: We allow unauthenticated GET request to 'list' specifically so users can choose their group during Registration.
$action = $_GET['action'] ?? '';
$db = get_db();

switch ($action) {

    // 1. List Groups (Public / Logged-in users)
    case 'list':
        $query = "
            SELECT g.id, g.name, g.description, g.spoc_id, g.created_at,
                   u.name as spoc_name, u.email as spoc_email
            FROM groups g
            LEFT JOIN users u ON g.spoc_id = u.id
            ORDER BY g.name ASC
        ";
        $stmt = $db->query($query);
        $groups = $stmt->fetchAll();

        // Convert types appropriately for JSON
        foreach ($groups as &$group) {
            $group['id'] = (int)$group['id'];
            $group['spoc_id'] = $group['spoc_id'] ? (int)$group['spoc_id'] : null;
        }

        send_json($groups);
        break;

    // 2. Create Group (Admin only)
    case 'create':
        require_role('admin');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
        $spoc_id = !empty($data['spoc_id']) ? (int)$data['spoc_id'] : null;

        if (empty($name)) {
            send_json(['error' => 'Group name is required'], 400);
        }

        // Verify duplicate group name
        $stmt = $db->prepare("SELECT id FROM groups WHERE name = :name");
        $stmt->execute([':name' => $name]);
        if ($stmt->fetch()) {
            send_json(['error' => 'A group with this name already exists'], 400);
        }

        $db->beginTransaction();
        try {
            // Insert group
            $stmt = $db->prepare("
                INSERT INTO groups (name, description, spoc_id, created_at) 
                VALUES (:name, :description, :spoc_id, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([
                ':name' => $name,
                ':description' => $description,
                ':spoc_id' => $spoc_id
            ]);
            $new_group_id = $db->lastInsertId();

            // If a SPOC was selected, update that user's group_id and ensure their role is 'spoc'
            if ($spoc_id) {
                // Fetch target user's current role and group
                $stmt = $db->prepare("SELECT role, group_id FROM users WHERE id = :id");
                $stmt->execute([':id' => $spoc_id]);
                $user = $stmt->fetch();
                
                if ($user) {
                    // Update user's group_id and role to 'spoc'
                    $stmt = $db->prepare("UPDATE users SET group_id = :group_id, role = 'spoc' WHERE id = :id");
                    $stmt->execute([
                        ':group_id' => $new_group_id,
                        ':id' => $spoc_id
                    ]);
                }
            }

            $db->commit();
            send_json(['message' => 'Group created successfully', 'group_id' => (int)$new_group_id]);

        } catch (Exception $e) {
            $db->rollBack();
            send_json(['error' => 'Group creation failed: ' . $e->getMessage()], 500);
        }
        break;

    // 3. Update Group (Admin only)
    case 'update':
        require_role('admin');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $id = (int)($data['id'] ?? 0);
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
        $spoc_id = !empty($data['spoc_id']) ? (int)$data['spoc_id'] : null;

        if (empty($id) || empty($name)) {
            send_json(['error' => 'ID and Group name are required'], 400);
        }

        // Fetch existing group details
        $stmt = $db->prepare("SELECT * FROM groups WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $old_group = $stmt->fetch();
        if (!$old_group) {
            send_json(['error' => 'Group not found'], 404);
        }

        // Check duplicate name
        $stmt = $db->prepare("SELECT id FROM groups WHERE name = :name AND id != :id");
        $stmt->execute([':name' => $name, ':id' => $id]);
        if ($stmt->fetch()) {
            send_json(['error' => 'Another group with this name already exists'], 400);
        }

        $db->beginTransaction();
        try {
            // Update group fields
            $stmt = $db->prepare("
                UPDATE groups 
                SET name = :name, description = :description, spoc_id = :spoc_id 
                WHERE id = :id
            ");
            $stmt->execute([
                ':name' => $name,
                ':description' => $description,
                ':spoc_id' => $spoc_id,
                ':id' => $id
            ]);

            // Handshake updates:
            // 1. If the SPOC was changed, clear the role of the OLD SPOC (demote to 'member' if they have no other group, or just let them retain, but standard is they are no longer SPOC of this group)
            if ($old_group['spoc_id'] && $old_group['spoc_id'] != $spoc_id) {
                // Check if they are SPOC of any other group
                $stmt = $db->prepare("SELECT COUNT(*) as count FROM groups WHERE spoc_id = :old_spoc AND id != :current_id");
                $stmt->execute([':old_spoc' => $old_group['spoc_id'], ':current_id' => $id]);
                $other_spoc_count = $stmt->fetch()['count'];

                if ($other_spoc_count == 0) {
                    // Demote to member since they don't oversee any group now
                    $stmt = $db->prepare("UPDATE users SET role = 'member' WHERE id = :id AND role = 'spoc'");
                    $stmt->execute([':id' => $old_group['spoc_id']]);
                }
            }

            // 2. If a new SPOC was assigned, update their user role and group_id
            if ($spoc_id) {
                $stmt = $db->prepare("UPDATE users SET role = 'spoc', group_id = :group_id WHERE id = :id");
                $stmt->execute([
                    ':group_id' => $id,
                    ':id' => $spoc_id
                ]);
            }

            $db->commit();
            send_json(['message' => 'Group updated successfully']);

        } catch (Exception $e) {
            $db->rollBack();
            send_json(['error' => 'Group update failed: ' . $e->getMessage()], 500);
        }
        break;

    // 4. Delete Group (Admin only)
    case 'delete':
        require_role('admin');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $id = (int)($data['id'] ?? 0);

        if (empty($id)) {
            send_json(['error' => 'Group ID is required'], 400);
        }

        $stmt = $db->prepare("SELECT * FROM groups WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $group = $stmt->fetch();
        if (!$group) {
            send_json(['error' => 'Group not found'], 404);
        }

        $db->beginTransaction();
        try {
            // Clean up: For users in this group, set their group_id to null. For SPOCs, demote role to 'member'.
            if ($group['spoc_id']) {
                $stmt = $db->prepare("UPDATE users SET role = 'member', group_id = NULL WHERE id = :spoc_id");
                $stmt->execute([':spoc_id' => $group['spoc_id']]);
            }

            $stmt = $db->prepare("UPDATE users SET group_id = NULL WHERE group_id = :group_id");
            $stmt->execute([':group_id' => $id]);

            // Tasks assigned to this group will be cascade deleted automatically by the foreign key constraint.
            $stmt = $db->prepare("DELETE FROM groups WHERE id = :id");
            $stmt->execute([':id' => $id]);

            $db->commit();
            send_json(['message' => 'Group deleted successfully']);

        } catch (Exception $e) {
            $db->rollBack();
            send_json(['error' => 'Group deletion failed: ' . $e->getMessage()], 500);
        }
        break;

    default:
        send_json(['error' => 'Invalid action endpoint'], 404);
        break;
}
