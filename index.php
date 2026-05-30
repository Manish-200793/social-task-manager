<?php
/**
 * Main App Controller Dashboard - Social Task Manager
 */
require_once __DIR__ . '/config.php';

// Route guards
if (!is_logged_in()) {
    header('Location: login.php');
    exit;
}

$user_name = $_SESSION['user_name'];
$user_role = $_SESSION['user_role'];
$user_email = $_SESSION['user_email'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - Dashboard</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- FontAwesome Icons for visual flair -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Application Premium Glassmorphism Styles -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Chart.js CDN for visual reports -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

    <div id="app-layout">
        
        <!-- SIDEBAR -->
        <aside id="sidebar">
            <div class="sidebar-header">
                <div class="brand-container">
                    <div class="brand-logo">S</div>
                    <div class="brand-name"><?php echo APP_NAME; ?></div>
                </div>
                <button class="sidebar-toggle" onclick="toggleSidebar()">
                    <i class="fa-solid fa-chevron-left" id="toggle-icon"></i>
                </button>
            </div>
            
            <nav class="sidebar-nav">
                <!-- Dashboard link (All users) -->
                <div class="nav-item active" id="nav-dashboard" onclick="switchView('dashboard')">
                    <div class="nav-icon"><i class="fa-solid fa-chart-pie"></i></div>
                    <span class="nav-text">Dashboard</span>
                </div>
                
                <!-- My Tasks link (All users, but primarily Team Members) -->
                <div class="nav-item" id="nav-my-tasks" onclick="switchView('my-tasks')">
                    <div class="nav-icon"><i class="fa-solid fa-list-check"></i></div>
                    <span class="nav-text">My Tasks</span>
                </div>
                
                <!-- Group Oversight link (SPOC and Admin only) -->
                <?php if ($user_role === 'admin' || $user_role === 'spoc'): ?>
                <div class="nav-item" id="nav-group-tasks" onclick="switchView('group-tasks')">
                    <div class="nav-icon"><i class="fa-solid fa-people-group"></i></div>
                    <span class="nav-text">Group Overview</span>
                </div>
                <?php endif; ?>
                
                <!-- User Administration (Admin only) -->
                <?php if ($user_role === 'admin'): ?>
                <div class="nav-item" id="nav-users" onclick="switchView('users')">
                    <div class="nav-icon"><i class="fa-solid fa-users-gear"></i></div>
                    <span class="nav-text">Manage Team</span>
                </div>
                
                <!-- Group/Department Configuration (Admin only) -->
                <div class="nav-item" id="nav-groups" onclick="switchView('groups')">
                    <div class="nav-icon"><i class="fa-solid fa-network-wired"></i></div>
                    <span class="nav-text">Departments</span>
                </div>
                <?php endif; ?>
            </nav>
            
            <div class="sidebar-footer">
                <div class="user-avatar" id="current-user-avatar">
                    <?php echo strtoupper(substr($user_name, 0, 1)); ?>
                </div>
                <div class="user-info">
                    <span class="user-name" title="<?php echo htmlspecialchars($user_name); ?>"><?php echo htmlspecialchars($user_name); ?></span>
                    <span class="user-role"><?php echo $user_role; ?></span>
                </div>
                <div style="margin-left: auto; cursor: pointer; color: var(--text-secondary);" onclick="handleLogout()" title="Logout">
                    <i class="fa-solid fa-right-from-bracket nav-icon"></i>
                </div>
            </div>
        </aside>
        
        <!-- MAIN AREA -->
        <main id="main-content">
            
            <!-- HEADER -->
            <header id="top-header">
                <h2 class="view-title" id="current-view-title">Dashboard Overview</h2>
                <div class="header-actions">
                    <div class="notification-bell" onclick="showToast('No new notifications', 'info')">
                        <i class="fa-regular fa-bell"></i>
                        <div class="notification-badge"></div>
                    </div>
                    <div style="font-size: 13px; color: var(--text-secondary); display:flex; align-items:center; gap: 8px;">
                        <span class="role-badge <?php echo $user_role; ?>"><?php echo strtoupper($user_role); ?></span>
                    </div>
                </div>
            </header>
            
            <!-- DYNAMIC CONTENT HOLDER -->
            <div class="dashboard-container" id="view-holder">
                <!-- Content will load dynamically from app.js based on selected view -->
            </div>
            
        </main>
        
    </div>

    <!-- ========================================================
         MODALS & OVERLAYS 
         ======================================================== -->

    <!-- 1. Task Creation / Editing Modal -->
    <div class="modal-overlay" id="task-modal">
        <div class="modal-container">
            <div class="modal-header">
                <h3 class="modal-title" id="task-modal-title">Create Social Media Task</h3>
                <button class="modal-close" onclick="closeModal('task-modal')">&times;</button>
            </div>
            <form id="task-form" onsubmit="saveTask(event)">
                <input type="hidden" id="task-form-id">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="task-title" class="form-label">Task Title</label>
                        <input type="text" id="task-title" class="text-input" placeholder="e.g. Draft Twitter Captions for Product Launch" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="task-desc" class="form-label">Description / Deliverable Criteria</label>
                        <textarea id="task-desc" class="text-input" rows="4" placeholder="Detail the copy requirements, content pillars, taglines..." style="resize:none;"></textarea>
                    </div>

                    <div class="form-group">
                        <label for="task-group" class="form-label">Social Media Team (Department)</label>
                        <select id="task-group" class="select-input" onchange="loadAssigneesForGroup(this.value)" required>
                            <option value="">Select team department...</option>
                            <!-- Dynamically loaded -->
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="task-assignee" class="form-label">Assignee</label>
                        <select id="task-assignee" class="select-input" required>
                            <option value="">Select assignee...</option>
                            <!-- Dynamically loaded based on group -->
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="task-deadline" class="form-label">Deadline</label>
                        <input type="datetime-local" id="task-deadline" class="text-input" required>
                    </div>

                    <div class="form-group">
                        <label for="task-priority" class="form-label">Priority Level</label>
                        <select id="task-priority" class="select-input">
                            <option value="low">🟢 Low Priority</option>
                            <option value="medium" selected>🟡 Medium Priority</option>
                            <option value="high">🔴 High Priority</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('task-modal')">Cancel</button>
                    <button type="submit" class="btn">Assign Task</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 2. Task View Detail / Review Approval Modal -->
    <div class="modal-overlay" id="task-detail-modal">
        <div class="modal-container" style="max-width: 550px;">
            <div class="modal-header">
                <h3 class="modal-title" id="detail-title">Task Title</h3>
                <button class="modal-close" onclick="closeModal('task-detail-modal')">&times;</button>
            </div>
            <div class="modal-body" style="gap:20px;">
                <!-- Review Feedback Warning Box (displays if returned to in_progress) -->
                <div id="detail-feedback-box" class="task-review-badge hidden">
                    <div class="feedback-history-title"><i class="fa-solid fa-circle-exclamation"></i> Action Required: Revision Requested</div>
                    <p id="detail-feedback-text">Feedback details go here.</p>
                </div>

                <div class="form-group">
                    <span class="form-label">Description</span>
                    <p id="detail-desc" style="font-size: 14px; background: rgba(0,0,0,0.2); padding: 12px; border-radius: 8px; border: 1px solid var(--border-glow); white-space: pre-wrap; word-break: break-all;"></p>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <span class="form-label">Assignee</span>
                        <div style="display:flex; align-items:center; gap:8px; font-size:14px;">
                            <div class="assignee-badge" id="detail-assignee-avatar">U</div>
                            <span id="detail-assignee-name">Name</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <span class="form-label">Team Channel</span>
                        <span id="detail-group" style="font-size: 14px; font-weight: 500; color: #93c5fd;">Group Name</span>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <span class="form-label">Priority</span>
                        <span id="detail-priority" class="priority-tag">Medium</span>
                    </div>
                    <div class="form-group">
                        <span class="form-label">Deadline</span>
                        <span id="detail-deadline" style="font-size:14px; font-weight:600;"><i class="fa-regular fa-clock"></i> Date</span>
                    </div>
                </div>

                <div class="form-group">
                    <span class="form-label">Current Status</span>
                    <div style="display:flex; gap:10px; align-items:center;">
                        <span id="detail-status-badge" class="role-badge member">IN PROGRESS</span>
                        <!-- Status Update select visible to assignee or admin/spoc -->
                        <select id="update-status-select" class="select-input" style="padding: 6px 12px; font-size:13px;" onchange="submitStatusUpdate(this.value)">
                            <option value="todo">To Do</option>
                            <option value="in_progress">In Progress</option>
                            <option value="under_review">Submit for Review</option>
                        </select>
                    </div>
                </div>

                <!-- SPOC / Admin Approval Block -->
                <div id="spoc-approval-block" class="dev-debug-box hidden" style="background: rgba(139, 92, 246, 0.05); border-color: rgba(139, 92, 246, 0.3);">
                    <div class="dev-debug-title" style="color: #a78bfa;"><i class="fa-solid fa-user-shield"></i> SPOC / Admin Verification Control:</div>
                    <p style="font-size:12px; color: var(--text-secondary); margin-bottom: 12px;">
                        This task has been submitted for review. Please approve to mark completed, or reject with revision notes.
                    </p>
                    <div class="form-group" style="margin-bottom:12px;">
                        <label for="review-feedback" class="form-label">Review Notes / Feedback (Required if rejecting)</label>
                        <textarea id="review-feedback" class="text-input" rows="2" placeholder="Great work! OR Please correct the layout resolution..."></textarea>
                    </div>
                    <div style="display:flex; gap:12px;">
                        <button onclick="approveReview(true)" class="btn" style="flex:1; justify-content:center; background: var(--success);"><i class="fa-solid fa-check-circle"></i> Approve & Complete</button>
                        <button onclick="approveReview(false)" class="btn" style="flex:1; justify-content:center; background: var(--danger);"><i class="fa-solid fa-rotate-left"></i> Request Revision</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <!-- Delete task action (Admin/SPOC only) -->
                <button id="detail-delete-btn" class="btn btn-danger hidden" onclick="deleteActiveTask()" style="margin-right:auto;"><i class="fa-solid fa-trash-can"></i> Delete</button>
                <button class="btn btn-secondary" onclick="closeModal('task-detail-modal')">Close</button>
            </div>
        </div>
    </div>

    <!-- 3. User Editor Modal (Admin only) -->
    <div class="modal-overlay" id="user-modal">
        <div class="modal-container">
            <div class="modal-header">
                <h3 class="modal-title" id="user-modal-title">Add Team Member</h3>
                <button class="modal-close" onclick="closeModal('user-modal')">&times;</button>
            </div>
            <form id="user-form" onsubmit="saveUser(event)">
                <input type="hidden" id="user-form-id">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="user-name" class="form-label">Full Name</label>
                        <input type="text" id="user-name" class="text-input" placeholder="Sarah Jenkins" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="user-email" class="form-label">Email Address</label>
                        <input type="email" id="user-email" class="text-input" placeholder="sarah@company.com" required>
                    </div>

                    <div class="form-group">
                        <label for="user-password" class="form-label">Password (Leave blank to keep existing)</label>
                        <input type="password" id="user-password" class="text-input" placeholder="Choose secure password">
                    </div>

                    <div class="form-group">
                        <label for="user-role-select" class="form-label">System Access Role</label>
                        <select id="user-role-select" class="select-input" required>
                            <option value="member" selected>Team Member</option>
                            <option value="spoc">SPOC (Single Point of Contact)</option>
                            <option value="admin">Admin (Full Control)</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="user-group" class="form-label">Team Department</label>
                        <select id="user-group" class="select-input">
                            <option value="">No department assigned</option>
                            <!-- Dynamically loaded -->
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="user-status" class="form-label">Account Status</label>
                        <select id="user-status" class="select-input">
                            <option value="active" selected>Active</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('user-modal')">Cancel</button>
                    <button type="submit" class="btn">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 4. Group / Channel Editor Modal (Admin only) -->
    <div class="modal-overlay" id="group-modal">
        <div class="modal-container">
            <div class="modal-header">
                <h3 class="modal-title" id="group-modal-title">Create Department</h3>
                <button class="modal-close" onclick="closeModal('group-modal')">&times;</button>
            </div>
            <form id="group-form" onsubmit="saveGroup(event)">
                <input type="hidden" id="group-form-id">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="group-name" class="form-label">Department Name</label>
                        <input type="text" id="group-name" class="text-input" placeholder="e.g. TikTok Production" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="group-desc" class="form-label">Description / Mandate</label>
                        <textarea id="group-desc" class="text-input" rows="3" placeholder="Core activities and campaign scopes..."></textarea>
                    </div>

                    <div class="form-group">
                        <label for="group-spoc" class="form-label">Assign SPOC (Lead Overseer)</label>
                        <select id="group-spoc" class="select-input">
                            <option value="">No SPOC assigned</option>
                            <!-- Dynamically loaded list of users -->
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('group-modal')">Cancel</button>
                    <button type="submit" class="btn">Save Department</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Toast Notifications container -->
    <div id="toast-container"></div>

    <!-- PASS CURRENT USER DETAILS TO JS VARIABLES -->
    <script>
        const CURRENT_USER = {
            id: <?php echo $_SESSION['user_id']; ?>,
            name: <?php echo json_encode($user_name); ?>,
            email: <?php echo json_encode($user_email); ?>,
            role: <?php echo json_encode($user_role); ?>,
            group_id: <?php echo $_SESSION['group_id'] ? $_SESSION['group_id'] : 'null'; ?>
        };
    </script>
    
    <!-- Application JS Engine -->
    <script src="assets/js/app.js"></script>
</body>
</html>
