<?php
/**
 * Tasks Management REST API Endpoint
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

    // 1. List Tasks (Role-based filtering)
    case 'list':
        $query = "
            SELECT t.*, 
                   u.name as assignee_name, u.email as assignee_email,
                   creator.name as creator_name,
                   g.name as group_name
            FROM tasks t
            JOIN users u ON t.assignee_id = u.id
            JOIN users creator ON t.created_by = creator.id
            JOIN groups g ON t.group_id = g.id
        ";
        
        $params = [];
        $where_clauses = [];

        // Apply role-based visibility restrictions
        if ($user_role === 'member') {
            $where_clauses[] = "t.assignee_id = :my_id";
            $params[':my_id'] = $user_id;
        } elseif ($user_role === 'spoc') {
            // SPOC can see tasks for groups they oversee OR tasks assigned to them specifically
            if (!empty($overseen_groups)) {
                $group_placeholders = implode(',', array_map(function($i) { return ":grp_$i"; }, array_keys($overseen_groups)));
                $where_clauses[] = "(t.group_id IN ($group_placeholders) OR t.assignee_id = :my_id)";
                foreach ($overseen_groups as $index => $g_id) {
                    $params[":grp_$index"] = $g_id;
                }
                $params[':my_id'] = $user_id;
            } else {
                // If they are a SPOC but don't oversee any group, they only see tasks assigned to them
                $where_clauses[] = "t.assignee_id = :my_id";
                $params[':my_id'] = $user_id;
            }
        }
        // Admins can see ALL tasks (no where clauses added automatically)

        // Additional GET filters (e.g. by status, priority)
        if (!empty($_GET['status'])) {
            $where_clauses[] = "t.status = :status";
            $params[':status'] = $_GET['status'];
        }
        if (!empty($_GET['priority'])) {
            $where_clauses[] = "t.priority = :priority";
            $params[':priority'] = $_GET['priority'];
        }
        if (!empty($_GET['group_id'])) {
            $where_clauses[] = "t.group_id = :group_id";
            $params[':group_id'] = (int)$_GET['group_id'];
        }

        if (!empty($where_clauses)) {
            $query .= " WHERE " . implode(" AND ", $where_clauses);
        }

        $query .= " ORDER BY t.deadline ASC, t.id DESC";
        
        $stmt = $db->prepare($query);
        $stmt->execute($params);
        $tasks = $stmt->fetchAll();

        // Convert types appropriately for JSON
        foreach ($tasks as &$task) {
            $task['id'] = (int)$task['id'];
            $task['assignee_id'] = (int)$task['assignee_id'];
            $task['group_id'] = (int)$task['group_id'];
            $task['created_by'] = (int)$task['created_by'];
            
            // Format dates
            $task['is_overdue'] = (strtotime($task['deadline']) < time()) && ($task['status'] !== 'completed');
            $task['deadline_formatted'] = date('M d, Y H:i', strtotime($task['deadline']));
        }

        send_json($tasks);
        break;

    // 2. Create Task (Admin & SPOC only)
    case 'create':
        require_role(['admin', 'spoc']);
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $assignee_id = (int)($data['assignee_id'] ?? 0);
        $group_id = (int)($data['group_id'] ?? 0);
        $deadline = trim($data['deadline'] ?? '');
        $priority = trim($data['priority'] ?? 'medium');

        if (empty($title) || empty($assignee_id) || empty($group_id) || empty($deadline)) {
            send_json(['error' => 'Title, Assignee, Group, and Deadline are required'], 400);
        }

        // SPOC restrictions: Ensure they only assign tasks within groups they oversee
        if ($user_role === 'spoc' && !in_array($group_id, $overseen_groups)) {
            send_json(['error' => 'Forbidden: You can only create tasks for groups you oversee.'], 403);
        }

        // Verify assignee exists
        $stmt = $db->prepare("SELECT id, role, group_id FROM users WHERE id = :id AND status = 'active'");
        $stmt->execute([':id' => $assignee_id]);
        $assignee = $stmt->fetch();
        if (!$assignee) {
            send_json(['error' => 'Selected assignee does not exist or is inactive'], 400);
        }

        // Verify assignee is in the correct group (unless they are admin or assignee is a SPOC/Admin)
        if ($assignee['role'] === 'member' && $assignee['group_id'] != $group_id) {
            send_json(['error' => 'Assignee must belong to the selected group'], 400);
        }

        $stmt = $db->prepare("
            INSERT INTO tasks (title, description, assignee_id, group_id, created_by, deadline, status, priority, created_at, updated_at) 
            VALUES (:title, :description, :assignee_id, :group_id, :created_by, :deadline, 'todo', :priority, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':title' => $title,
            ':description' => $description,
            ':assignee_id' => $assignee_id,
            ':group_id' => $group_id,
            ':created_by' => $user_id,
            ':deadline' => date('Y-m-d H:i:s', strtotime($deadline)),
            ':priority' => $priority
        ]);

        send_json(['message' => 'Task created successfully', 'task_id' => (int)$db->lastInsertId()]);
        break;

    // 3. Update Task Status (All Users, with ownership restrictions)
    case 'update_status':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $task_id = (int)($data['task_id'] ?? 0);
        $new_status = trim($data['status'] ?? '');

        $allowed_statuses = ['todo', 'in_progress', 'under_review', 'completed'];
        if (!in_array($new_status, $allowed_statuses)) {
            send_json(['error' => 'Invalid task status'], 400);
        }

        // Fetch task
        $stmt = $db->prepare("SELECT * FROM tasks WHERE id = :id");
        $stmt->execute([':id' => $task_id]);
        $task = $stmt->fetch();

        if (!$task) {
            send_json(['error' => 'Task not found'], 404);
        }

        // Check Permissions
        if ($user_role === 'member') {
            // Team members can only update tasks assigned to them
            if ($task['assignee_id'] != $user_id) {
                send_json(['error' => 'Forbidden: You can only update tasks assigned to you'], 403);
            }
            
            // Team members cannot directly mark a task as 'completed' (must go to 'under_review' for SPOC approval)
            if ($new_status === 'completed') {
                send_json(['error' => 'Forbidden: Only SPOC or Admin can approve and complete tasks. Please set status to Under Review instead.'], 403);
            }
        } elseif ($user_role === 'spoc') {
            // SPOCs can update tasks in their overseen groups OR tasks assigned to them
            $is_overseeing = in_array($task['group_id'], $overseen_groups);
            $is_assignee = ($task['assignee_id'] == $user_id);
            
            if (!$is_overseeing && !$is_assignee) {
                send_json(['error' => 'Forbidden: You do not have permissions to update this task'], 403);
            }
        }
        // Admins can update any task

        // Update status and set updated_at timestamp
        $stmt = $db->prepare("UPDATE tasks SET status = :status, feedback = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $stmt->execute([
            ':status' => $new_status,
            ':id' => $task_id
        ]);

        send_json(['message' => 'Task status updated to ' . $new_status]);
        break;

    // 4. Approve / Reject Task with Feedback (Admin & SPOC only)
    case 'approve_task':
        require_role(['admin', 'spoc']);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $task_id = (int)($data['task_id'] ?? 0);
        $decision = trim($data['decision'] ?? ''); // 'approve' (completed) or 'reject' (in_progress)
        $feedback = trim($data['feedback'] ?? '');

        if ($decision !== 'approve' && $decision !== 'reject') {
            send_json(['error' => 'Decision must be either approve or reject'], 400);
        }

        // Fetch task
        $stmt = $db->prepare("SELECT * FROM tasks WHERE id = :id");
        $stmt->execute([':id' => $task_id]);
        $task = $stmt->fetch();

        if (!$task) {
            send_json(['error' => 'Task not found'], 404);
        }

        // SPOC restriction: Ensure they oversee the group
        if ($user_role === 'spoc' && !in_array($task['group_id'], $overseen_groups)) {
            send_json(['error' => 'Forbidden: You can only approve/reject tasks for groups you oversee.'], 403);
        }

        if ($decision === 'approve') {
            $status = 'completed';
            $feedback_text = null; // Clear feedback upon completion
        } else {
            $status = 'in_progress';
            $feedback_text = $feedback ?: 'Task requires revision.'; // Ensure there is feedback if rejected
        }

        $stmt = $db->prepare("
            UPDATE tasks 
            SET status = :status, feedback = :feedback, updated_at = CURRENT_TIMESTAMP 
            WHERE id = :id
        ");
        $stmt->execute([
            ':status' => $status,
            ':feedback' => $feedback_text,
            ':id' => $task_id
        ]);

        $msg = ($decision === 'approve') ? 'Task approved and marked as Completed.' : 'Task sent back with revision feedback.';
        send_json(['message' => $msg]);
        break;

    // 5. Delete Task (Admin & SPOC only)
    case 'delete':
        require_role(['admin', 'spoc']);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            send_json(['error' => 'Method not allowed'], 405);
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $task_id = (int)($data['task_id'] ?? 0);

        // Fetch task
        $stmt = $db->prepare("SELECT * FROM tasks WHERE id = :id");
        $stmt->execute([':id' => $task_id]);
        $task = $stmt->fetch();

        if (!$task) {
            send_json(['error' => 'Task not found'], 404);
        }

        // SPOC restriction: Ensure they oversee the group
        if ($user_role === 'spoc' && !in_array($task['group_id'], $overseen_groups)) {
            send_json(['error' => 'Forbidden: You can only delete tasks for groups you oversee.'], 403);
        }

        $stmt = $db->prepare("DELETE FROM tasks WHERE id = :id");
        $stmt->execute([':id' => $task_id]);

        send_json(['message' => 'Task deleted successfully']);
        break;

    default:
        send_json(['error' => 'Invalid action endpoint'], 404);
        break;
}
