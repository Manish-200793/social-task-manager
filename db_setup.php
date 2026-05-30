<?php
/**
 * Database Setup and Seeder Script
 */

require_once __DIR__ . '/config.php';

$is_cli = (PHP_SAPI === 'cli');
$output_log = [];

function log_message($msg) {
    global $is_cli, $output_log;
    if ($is_cli) {
        echo $msg . "\n";
    } else {
        $output_log[] = htmlspecialchars($msg);
    }
}

try {
    log_message("Starting database setup...");
    $db = get_db();

    // 1. Read and execute database.sql
    if (!file_exists(__DIR__ . '/database.sql')) {
        throw new Exception("database.sql file not found.");
    }
    
    $sql = file_get_contents(__DIR__ . '/database.sql');
    
    if (DB_TYPE === 'sqlite') {
        $db->exec($sql);
        log_message("Tables created successfully in SQLite database.");
    } else {
        $queries = explode(';', $sql);
        foreach ($queries as $query) {
            $trimmed = trim($query);
            if (!empty($trimmed)) {
                $db->exec($trimmed);
            }
        }
        log_message("Tables created successfully in MySQL database.");
    }

    // 2. Check if users already exist to prevent duplicate seeding
    $stmt = $db->query("SELECT COUNT(*) as count FROM users");
    $row = $stmt->fetch();
    
    if ($row['count'] == 0) {
        log_message("Seeding default data...");

        // Create Default Groups
        $groups = [
            ['name' => 'Graphics & Design', 'description' => 'Creates social media banners, infographics, and layouts.'],
            ['name' => 'Content & Copywriting', 'description' => 'Drafts captions, blogs, and marketing scripts.'],
            ['name' => 'Video Production', 'description' => 'Edits reels, shorts, and longer video campaigns.'],
            ['name' => 'Ad Campaigns', 'description' => 'Manages paid promotions on Facebook, Instagram, and LinkedIn.']
        ];

        $insertGroup = $db->prepare("INSERT INTO groups (name, description) VALUES (:name, :description)");
        foreach ($groups as $g) {
            $insertGroup->execute($g);
        }
        log_message("Created 4 default departments/groups.");

        // Get group IDs
        $groupMap = [];
        $stmt = $db->query("SELECT id, name FROM groups");
        while ($gRow = $stmt->fetch()) {
            $groupMap[$gRow['name']] = $gRow['id'];
        }

        // Create Seed Users
        $adminPassword = password_hash('Admin@123', PASSWORD_BCRYPT);
        $spocPassword = password_hash('Spoc@123', PASSWORD_BCRYPT);
        $memberPassword = password_hash('Member@123', PASSWORD_BCRYPT);

        $insertUser = $db->prepare("INSERT INTO users (email, password_hash, name, role, group_id, status) VALUES (:email, :password_hash, :name, :role, :group_id, 'active')");
        
        // 1. Admin
        $insertUser->execute([
            ':email' => 'admin@socialtask.com',
            ':password_hash' => $adminPassword,
            ':name' => 'Admin User',
            ':role' => 'admin',
            ':group_id' => null
        ]);
        $adminId = $db->lastInsertId();

        // 2. SPOC (assigned to Content & Copywriting)
        $contentGroupId = $groupMap['Content & Copywriting'];
        $insertUser->execute([
            ':email' => 'spoc@socialtask.com',
            ':password_hash' => $spocPassword,
            ':name' => 'Sarah Poc (Content Lead)',
            ':role' => 'spoc',
            ':group_id' => $contentGroupId
        ]);
        $spocId = $db->lastInsertId();

        // Update the Content & Copywriting group to set its spoc_id
        $updateGroup = $db->prepare("UPDATE groups SET spoc_id = :spoc_id WHERE id = :id");
        $updateGroup->execute([
            ':spoc_id' => $spocId,
            ':id' => $contentGroupId
        ]);

        // 3. Team Member (assigned to Content & Copywriting)
        $insertUser->execute([
            ':email' => 'member@socialtask.com',
            ':password_hash' => $memberPassword,
            ':name' => 'Mike Member (Copywriter)',
            ':role' => 'member',
            ':group_id' => $contentGroupId
        ]);
        $memberId = $db->lastInsertId();

        // 4. Another Team Member (assigned to Graphics & Design)
        $graphicsGroupId = $groupMap['Graphics & Design'];
        $insertUser->execute([
            ':email' => 'designer@socialtask.com',
            ':password_hash' => $memberPassword,
            ':name' => 'Dani Designer',
            ':role' => 'member',
            ':group_id' => $graphicsGroupId
        ]);
        $designerId = $db->lastInsertId();

        log_message("Created seed users: Admin, SPOC, and Team Members.");

        // Create Sample Tasks
        $tasks = [
            [
                ':title' => 'Draft Instagram Captions for June Product Launch',
                ':description' => 'Write 5 engaging captions highlighting the new summer product line. Include call-to-actions and trending hashtags.',
                ':assignee_id' => $memberId,
                ':group_id' => $contentGroupId,
                ':created_by' => $spocId,
                ':deadline' => date('Y-m-d H:i:s', strtotime('+3 days')),
                ':status' => 'in_progress',
                ':priority' => 'high'
            ],
            [
                ':title' => 'Design Banner for Facebook Ad',
                ':description' => 'Create a 1200x628px banner promoting the summer discount event. Ensure brand colors are maintained.',
                ':assignee_id' => $designerId,
                ':group_id' => $graphicsGroupId,
                ':created_by' => $adminId,
                ':deadline' => date('Y-m-d H:i:s', strtotime('+5 days')),
                ':status' => 'todo',
                ':priority' => 'medium'
            ],
            [
                ':title' => 'Weekly Social Media Metrics Report',
                ':description' => 'Compile and format engagement, reach, and conversion statistics from Facebook, Insta, and Twitter for the past week.',
                ':assignee_id' => $memberId,
                ':group_id' => $contentGroupId,
                ':created_by' => $spocId,
                ':deadline' => date('Y-m-d H:i:s', strtotime('-1 days')),
                ':status' => 'todo',
                ':priority' => 'low'
            ],
            [
                ':title' => 'Draft Blog Post: 10 Social Media Trends for 2026',
                ':description' => 'Write a comprehensive 1200-word blog post. This is ready for review by the SPOC.',
                ':assignee_id' => $memberId,
                ':group_id' => $contentGroupId,
                ':created_by' => $memberId,
                ':deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
                ':status' => 'under_review',
                ':priority' => 'high'
            ]
        ];

        $insertTask = $db->prepare("INSERT INTO tasks (title, description, assignee_id, group_id, created_by, deadline, status, priority, created_at, updated_at) 
            VALUES (:title, :description, :assignee_id, :group_id, :created_by, :deadline, :status, :priority, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        
        foreach ($tasks as $t) {
            $insertTask->execute($t);
        }
        log_message("Created sample tasks.");
        log_message("Database setup and seeding completed successfully!");
    } else {
        log_message("Database is already seeded with default values.");
    }

} catch (Exception $e) {
    log_message("ERROR: " . $e->getMessage());
    if ($is_cli) {
        exit(1);
    }
}

// Render HTML page if accessed via web browser
if (!$is_cli) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup - Social Task Manager</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-color: #0b0f19;
            --panel-bg: rgba(22, 30, 46, 0.7);
            --border-color: rgba(255, 255, 255, 0.08);
            --primary: #3b82f6;
            --success: #10b981;
            --error: #ef4444;
            --text-main: #f3f4f6;
            --text-muted: #9ca3af;
        }
        body {
            background-color: var(--bg-color);
            color: var(--text-main);
            font-family: 'Inter', sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
            box-sizing: border-box;
        }
        .container {
            background: var(--panel-bg);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 40px;
            max-width: 600px;
            width: 100%;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            text-align: center;
        }
        h1 {
            font-family: 'Outfit', sans-serif;
            margin-top: 0;
            background: linear-gradient(135deg, #60a5fa, #3b82f6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .log-box {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 20px;
            text-align: left;
            font-family: monospace;
            font-size: 14px;
            max-height: 250px;
            overflow-y: auto;
            margin: 25px 0;
            color: #a7f3d0;
        }
        .log-line {
            margin-bottom: 8px;
            line-height: 1.4;
        }
        .log-line:last-child {
            margin-bottom: 0;
        }
        .btn {
            background: var(--primary);
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 12px 24px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s ease;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }
        .credentials-box {
            background: rgba(59, 130, 246, 0.1);
            border: 1px dashed rgba(59, 130, 246, 0.3);
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 25px;
            font-size: 14px;
            text-align: left;
        }
        .cred-title {
            font-weight: 600;
            color: #93c5fd;
            margin-bottom: 8px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Social Task Manager Setup</h1>
        <p style="color: var(--text-muted);">Database initialization and configuration diagnostics.</p>
        
        <div class="log-box">
            <?php foreach ($output_log as $line): ?>
                <div class="log-line"><?php echo $line; ?></div>
            <?php endforeach; ?>
        </div>

        <div class="credentials-box">
            <div class="cred-title">🔑 Default Test Credentials:</div>
            <div style="margin-bottom: 5px;"><strong>Admin:</strong> admin@socialtask.com (Admin@123)</div>
            <div style="margin-bottom: 5px;"><strong>SPOC:</strong> spoc@socialtask.com (Spoc@123)</div>
            <div><strong>Team Member:</strong> member@socialtask.com (Member@123)</div>
        </div>

        <a href="login.php" class="btn">Proceed to Login</a>
    </div>
</body>
</html>
<?php
}
?>
