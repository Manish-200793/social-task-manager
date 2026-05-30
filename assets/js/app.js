/**
 * Core Application JS Engine
 * Orchestrates views, API CRUD interactions, Kanban columns, charts, and modals.
 */

// Global State
let activeView = 'dashboard';
let activeTaskId = null;
let currentChart1 = null;
let currentChart2 = null;

// Initialize app on load
document.addEventListener('DOMContentLoaded', () => {
    switchView('dashboard');
    
    // Auto-expand/collapse sidebar based on viewport width
    if (window.innerWidth < 900) {
        document.getElementById('sidebar').classList.add('collapsed');
    }
});

/**
 * Toggle Sidebar collapse
 */
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const toggleIcon = document.getElementById('toggle-icon');
    
    sidebar.classList.toggle('collapsed');
    
    if (sidebar.classList.contains('collapsed')) {
        toggleIcon.className = 'fa-solid fa-chevron-right';
    } else {
        toggleIcon.className = 'fa-solid fa-chevron-left';
    }
    
    // Redraw charts if present to fit new layout width
    setTimeout(recreateCharts, 310);
}

/**
 * Custom Toast Notification System
 */
function showToast(message, type = 'success') {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    
    let icon = 'ℹ️';
    if (type === 'success') icon = '✅';
    if (type === 'error') icon = '❌';
    if (type === 'warning') icon = '⚠️';
    
    toast.innerHTML = `<span>${icon}</span> <span>${message}</span>`;
    container.appendChild(toast);

    setTimeout(() => {
        toast.classList.add('toast-out');
        toast.addEventListener('animationend', () => {
            toast.remove();
        });
    }, 3500);
}

/**
 * Handle Logout Action
 */
async function handleLogout() {
    if (!confirm('Are you sure you want to sign out?')) return;
    
    try {
        const response = await fetch('api/auth.php?action=logout', { method: 'POST' });
        const result = await response.json();
        
        showToast(result.message || 'Logged out successfully', 'success');
        setTimeout(() => {
            window.location.href = 'login.php';
        }, 1000);
    } catch (err) {
        showToast('Logout failed', 'error');
    }
}

/**
 * Modal Visibility Controllers
 */
function openModal(modalId) {
    document.getElementById(modalId).style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
    
    // Clear forms when closing modals
    if (modalId === 'task-modal') {
        document.getElementById('task-form').reset();
        document.getElementById('task-form-id').value = '';
    } else if (modalId === 'user-modal') {
        document.getElementById('user-form').reset();
        document.getElementById('user-form-id').value = '';
    } else if (modalId === 'group-modal') {
        document.getElementById('group-form').reset();
        document.getElementById('group-form-id').value = '';
    }
}

/**
 * Main View Switcher
 */
function switchView(viewName) {
    activeView = viewName;
    
    // Remove active class from all sidebar nav elements
    document.querySelectorAll('.nav-item').forEach(item => item.classList.remove('active'));
    
    // Set active header title and class
    const navItem = document.getElementById(`nav-${viewName}`);
    if (navItem) navItem.classList.add('active');
    
    const titleNode = document.getElementById('current-view-title');
    
    // Clear current view content
    const holder = document.getElementById('view-holder');
    holder.innerHTML = '<div style="display:flex; justify-content:center; padding: 40px;"><i class="fa-solid fa-circle-notch fa-spin fa-2x" style="color:var(--primary);"></i></div>';
    
    // Router logic
    switch(viewName) {
        case 'dashboard':
            titleNode.textContent = 'Dashboard Overview';
            loadDashboard();
            break;
        case 'my-tasks':
            titleNode.textContent = 'My Assigned Tasks';
            loadMyTasks();
            break;
        case 'group-tasks':
            titleNode.textContent = 'Department Oversight';
            loadGroupTasks();
            break;
        case 'users':
            titleNode.textContent = 'Manage Team Members';
            loadUsers();
            break;
        case 'groups':
            titleNode.textContent = 'Configure Social Media Departments';
            loadGroups();
            break;
    }
}

/**
 * ------------------------------------------------------------------
 * VIEW 1: DASHBOARD VIEW
 * ------------------------------------------------------------------
 */
async function loadDashboard() {
    try {
        const [tasks, groups] = await Promise.all([
            fetch('api/tasks.php?action=list').then(r => r.json()),
            fetch('api/groups.php?action=list').then(r => r.json())
        ]);
        
        if (tasks.error || groups.error) {
            throw new Error(tasks.error || groups.error);
        }
        
        // Calculate statistics
        const total = tasks.length;
        const todo = tasks.filter(t => t.status === 'todo').length;
        const progress = tasks.filter(t => t.status === 'in_progress').length;
        const review = tasks.filter(t => t.status === 'under_review').length;
        const completed = tasks.filter(t => t.status === 'completed').length;
        const overdue = tasks.filter(t => t.is_overdue).length;

        // Render dashboard HTML shell
        const holder = document.getElementById('view-holder');
        holder.innerHTML = `
            <!-- Metrics Cards Row -->
            <div class="metrics-grid">
                <div class="metric-card">
                    <div class="metric-header">
                        <span class="metric-title">Total Campaigns</span>
                        <div class="metric-icon blue"><i class="fa-solid fa-folder-open"></i></div>
                    </div>
                    <span class="metric-value">${total}</span>
                    <span class="metric-subtitle">Assigned social projects</span>
                </div>
                <div class="metric-card">
                    <div class="metric-header">
                        <span class="metric-title">Active Workload</span>
                        <div class="metric-icon yellow"><i class="fa-solid fa-spinner"></i></div>
                    </div>
                    <span class="metric-value">${progress}</span>
                    <span class="metric-subtitle">Tasks in progress</span>
                </div>
                <div class="metric-card">
                    <div class="metric-header">
                        <span class="metric-title">Under Review</span>
                        <div class="metric-icon purple"><i class="fa-solid fa-hourglass-half"></i></div>
                    </div>
                    <span class="metric-value">${review}</span>
                    <span class="metric-subtitle">Awaiting SPOC verification</span>
                </div>
                <div class="metric-card">
                    <div class="metric-header">
                        <span class="metric-title">Overdue Alerts</span>
                        <div class="metric-icon" style="background:rgba(239,68,68,0.15); color:var(--danger);"><i class="fa-solid fa-triangle-exclamation"></i></div>
                    </div>
                    <span class="metric-value" style="color:${overdue > 0 ? 'var(--danger)' : 'var(--text-primary)'}">${overdue}</span>
                    <span class="metric-subtitle">Missed deadlines</span>
                </div>
            </div>

            <!-- Charts Row -->
            <div class="charts-row">
                <div class="content-panel" style="display:flex; flex-direction:column; align-items:center;">
                    <div class="panel-header" style="width:100%;"><h3 class="panel-title">Task Completion Rate</h3></div>
                    <div style="position:relative; height:220px; width:220px; margin-top: 10px;">
                        <canvas id="completionChart"></canvas>
                    </div>
                </div>
                <div class="content-panel" style="display:flex; flex-direction:column;">
                    <div class="panel-header"><h3 class="panel-title">Department Workload Allocation</h3></div>
                    <div style="position:relative; height:220px; width:100%;">
                        <canvas id="workloadChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Recent Active Tasks -->
            <div class="content-panel">
                <div class="panel-header">
                    <h3 class="panel-title">Recent Campaigns & Subtasks</h3>
                </div>
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Campaign Task</th>
                                <th>Assignee</th>
                                <th>Department</th>
                                <th>Priority</th>
                                <th>Deadline</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="recent-tasks-tbody">
                            <!-- Dynamically loaded -->
                        </tbody>
                    </table>
                </div>
            </div>
        `;

        // Render Recent Tasks Table rows
        const tbody = document.getElementById('recent-tasks-tbody');
        if (tasks.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; color:var(--text-secondary); padding: 20px;">No social media tasks found.</td></tr>';
        } else {
            // Show latest 5 tasks
            tasks.slice(0, 5).forEach(task => {
                const tr = document.createElement('tr');
                tr.style.cursor = 'pointer';
                tr.onclick = () => openTaskDetails(task.id);
                
                const initials = task.assignee_name.split(' ').map(n=>n[0]).join('');
                
                tr.innerHTML = `
                    <td style="font-weight:600;">${task.title}</td>
                    <td>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <div class="assignee-badge" style="background:${getRandomColor(task.assignee_id)};">${initials}</div>
                            <span>${task.assignee_name}</span>
                        </div>
                    </td>
                    <td><span style="color:#93c5fd; font-weight:500;">${task.group_name}</span></td>
                    <td><span class="priority-tag ${task.priority}">${task.priority}</span></td>
                    <td><span class="${task.is_overdue ? 'task-deadline overdue' : 'task-deadline'}">${task.deadline_formatted}</span></td>
                    <td><span class="role-badge ${getRoleColorClassForStatus(task.status)}">${task.status.replace('_', ' ')}</span></td>
                `;
                tbody.appendChild(tr);
            });
        }

        // Draw Charts
        renderDashboardCharts(todo + progress + review, completed, groups, tasks);

    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * Render ChartJS visual reports
 */
function renderDashboardCharts(incomplete, completed, groups, tasks) {
    // 1. Completion rate chart (Donut)
    const ctx1 = document.getElementById('completionChart');
    if (ctx1) {
        if (incomplete === 0 && completed === 0) {
            // No data placeholder chart
            currentChart1 = new Chart(ctx1, {
                type: 'doughnut',
                data: {
                    labels: ['No Tasks Assigned'],
                    datasets: [{
                        data: [1],
                        backgroundColor: ['rgba(255,255,255,0.05)'],
                        borderColor: ['rgba(255,255,255,0.08)'],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } }
                }
            });
        } else {
            currentChart1 = new Chart(ctx1, {
                type: 'doughnut',
                data: {
                    labels: ['Pending Work', 'Completed'],
                    datasets: [{
                        data: [incomplete, completed],
                        backgroundColor: ['rgba(59, 130, 246, 0.15)', '#10b981'],
                        borderColor: ['rgba(59, 130, 246, 0.30)', '#10b981'],
                        borderWidth: 1,
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { color: '#f3f4f6', font: { family: 'Inter', size: 12 } }
                        }
                    },
                    cutout: '75%'
                }
            });
        }
    }

    // 2. Department workload allocation (Bar)
    const ctx2 = document.getElementById('workloadChart');
    if (ctx2) {
        const groupLabels = groups.map(g => g.name);
        const groupTaskCounts = groups.map(g => tasks.filter(t => t.group_id === g.id).length);

        currentChart2 = new Chart(ctx2, {
            type: 'bar',
            data: {
                labels: groupLabels,
                datasets: [{
                    label: 'Tasks Count',
                    data: groupTaskCounts,
                    backgroundColor: 'rgba(59, 130, 246, 0.4)',
                    borderColor: 'var(--primary)',
                    borderWidth: 1,
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#9ca3af', font: { family: 'Inter', size: 10 } }
                    },
                    y: {
                        grid: { color: 'rgba(255,255,255,0.05)' },
                        ticks: { stepSize: 1, color: '#9ca3af', font: { family: 'Inter', size: 10 } }
                    }
                }
            });
        }
    }
}

function recreateCharts() {
    if (activeView === 'dashboard') {
        if (currentChart1) currentChart1.resize();
        if (currentChart2) currentChart2.resize();
    }
}

/**
 * ------------------------------------------------------------------
 * VIEW 2: MY ASSIGNED TASKS (KANBAN BOARD)
 * ------------------------------------------------------------------
 */
async function loadMyTasks() {
    try {
        const tasks = await fetch('api/tasks.php?action=list').then(r => r.json());
        
        if (tasks.error) {
            throw new Error(tasks.error);
        }
        
        renderKanbanBoard(tasks);
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * Build dynamic Kanban layout
 */
function renderKanbanBoard(tasks) {
    const holder = document.getElementById('view-holder');
    holder.innerHTML = `
        <div class="kanban-board">
            <!-- TODO COLUMN -->
            <div class="kanban-column">
                <div class="column-header">
                    <span class="column-title"><span class="column-indicator todo"></span> To Do</span>
                    <span class="task-count" id="count-todo">0</span>
                </div>
                <div class="column-tasks" id="tasks-todo"></div>
            </div>

            <!-- IN PROGRESS COLUMN -->
            <div class="kanban-column">
                <div class="column-header">
                    <span class="column-title"><span class="column-indicator progress"></span> In Progress</span>
                    <span class="task-count" id="count-in_progress">0</span>
                </div>
                <div class="column-tasks" id="tasks-in_progress"></div>
            </div>

            <!-- UNDER REVIEW COLUMN -->
            <div class="kanban-column">
                <div class="column-header">
                    <span class="column-title"><span class="column-indicator review"></span> Under Review</span>
                    <span class="task-count" id="count-under_review">0</span>
                </div>
                <div class="column-tasks" id="tasks-under_review"></div>
            </div>

            <!-- COMPLETED COLUMN -->
            <div class="kanban-column">
                <div class="column-header">
                    <span class="column-title"><span class="column-indicator completed"></span> Completed</span>
                    <span class="task-count" id="count-completed">0</span>
                </div>
                <div class="column-tasks" id="tasks-completed"></div>
            </div>
        </div>
    `;

    // Map tasks into columns
    const columns = {
        'todo': document.getElementById('tasks-todo'),
        'in_progress': document.getElementById('tasks-in_progress'),
        'under_review': document.getElementById('tasks-under_review'),
        'completed': document.getElementById('tasks-completed')
    };

    const counts = { 'todo': 0, 'in_progress': 0, 'under_review': 0, 'completed': 0 };

    tasks.forEach(task => {
        const col = columns[task.status];
        if (col) {
            counts[task.status]++;
            const card = document.createElement('div');
            card.className = `task-card priority-${task.priority}`;
            card.onclick = () => openTaskDetails(task.id);
            
            // Build assignee avatar initials
            const initials = task.assignee_name.split(' ').map(n=>n[0]).join('');
            
            card.innerHTML = `
                <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                    <span class="priority-tag ${task.priority}">${task.priority}</span>
                    <span style="font-size: 10px; color: var(--text-muted); font-weight:600;">#${task.id}</span>
                </div>
                <h4 class="task-title">${task.title}</h4>
                <p class="task-description">${task.description || 'No description provided.'}</p>
                
                ${task.feedback ? `
                    <div style="background: rgba(239, 68, 68, 0.05); border: 1px solid rgba(239, 68, 68, 0.2); border-radius: 6px; padding: 6px; font-size: 11px; color:#fca5a5; margin-top:4px;">
                        <i class="fa-solid fa-comments"></i> <strong>Revision Notes:</strong> ${task.feedback}
                    </div>
                ` : ''}

                <div class="task-card-footer">
                    <span class="${task.is_overdue ? 'task-deadline overdue' : 'task-deadline'}">
                        <i class="fa-regular fa-clock"></i> ${task.deadline_formatted}
                    </span>
                    <div class="assignee-badge" style="background:${getRandomColor(task.assignee_id)};" title="Assignee: ${task.assignee_name}">${initials}</div>
                </div>
            `;
            col.appendChild(card);
        }
    });

    // Populate Column Task Counts
    Object.keys(counts).forEach(status => {
        document.getElementById(`count-${status}`).textContent = counts[status];
        
        // Show empty message inside column if count is 0
        if (counts[status] === 0) {
            columns[status].innerHTML = '<div style="text-align:center; color:var(--text-muted); font-size: 12px; padding: 30px 10px; border:1px dashed var(--border-glow); border-radius:8px;">No tasks.</div>';
        }
    });
}

/**
 * ------------------------------------------------------------------
 * VIEW 3: DEPARTMENT OVERSIGHT VIEW (SPOC/ADMIN)
 * ------------------------------------------------------------------
 */
async function loadGroupTasks() {
    try {
        const [tasks, groups] = await Promise.all([
            fetch('api/tasks.php?action=list').then(r => r.json()),
            fetch('api/groups.php?action=list').then(r => r.json())
        ]);
        
        if (tasks.error || groups.error) {
            throw new Error(tasks.error || groups.error);
        }
        
        const holder = document.getElementById('view-holder');
        
        // Build view markup with Create Task Button
        holder.innerHTML = `
            <div class="content-panel" style="padding:20px 30px; margin-bottom: 24px;">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
                    <div>
                        <h3 class="panel-title" style="margin-bottom:4px;">Campaign & Member Deliverables</h3>
                        <p style="font-size:12px; color:var(--text-muted);">Create campaigns, monitor deadlines, and approve/reject team submissions.</p>
                    </div>
                    <button class="btn" onclick="openCreateTaskModal()"><i class="fa-solid fa-plus"></i> Assign Campaign Task</button>
                </div>
            </div>

            <!-- Kanban Board -->
            <div id="group-kanban-container"></div>
        `;
        
        // Render identical Kanban populated with group-wide data
        const container = document.getElementById('group-kanban-container');
        const oldHolder = document.getElementById('view-holder');
        
        // Temporarily change view-holder node back-reference to run the same Kanban renderer
        const oldViewHolder = document.getElementById('view-holder');
        const fakeNode = { id: 'view-holder', set innerHTML(val) { container.innerHTML = val; } };
        
        // Hack: render kanban inside container instead of clearing holder
        const temp = document.getElementById;
        document.getElementById = function(id) {
            if (id === 'view-holder') return container;
            return temp.call(document, id);
        };
        
        renderKanbanBoard(tasks);
        
        // Restore document.getElementById
        document.getElementById = temp;

    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * ------------------------------------------------------------------
 * VIEW 4: MANAGE TEAM MEMBERS (ADMIN ONLY)
 * ------------------------------------------------------------------
 */
async function loadUsers() {
    try {
        const [users, groups] = await Promise.all([
            fetch('api/users.php?action=list').then(r => r.json()),
            fetch('api/groups.php?action=list').then(r => r.json())
        ]);
        
        if (users.error || groups.error) {
            throw new Error(users.error || groups.error);
        }

        const holder = document.getElementById('view-holder');
        holder.innerHTML = `
            <div class="content-panel">
                <div class="panel-header">
                    <h3 class="panel-title">Registered Team Members</h3>
                    <button class="btn" onclick="openAddUserModal()"><i class="fa-solid fa-user-plus"></i> Add Team Member</button>
                </div>
                
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Assigned Department</th>
                                <th>Status</th>
                                <th style="text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="users-tbody">
                            <!-- Loaded dynamically -->
                        </tbody>
                    </table>
                </div>
            </div>
        `;

        const tbody = document.getElementById('users-tbody');
        if (users.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:20px;">No users registered yet.</td></tr>';
        } else {
            users.forEach(user => {
                const tr = document.createElement('tr');
                
                const initials = user.name.split(' ').map(n=>n[0]).join('');
                
                tr.innerHTML = `
                    <td style="font-weight:600;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <div class="assignee-badge" style="background:${getRandomColor(user.id)};">${initials}</div>
                            <span>${user.name}</span>
                        </div>
                    </td>
                    <td>${user.email}</td>
                    <td><span class="role-badge ${user.role}">${user.role}</span></td>
                    <td><span style="color:#93c5fd; font-weight:500;">${user.group_name || 'Unassigned'}</span></td>
                    <td>
                        <span class="role-badge" style="background:${user.status === 'active' ? 'var(--success-glow)' : 'var(--danger-glow)'}; color:${user.status === 'active' ? 'var(--success)' : 'var(--danger)'};">
                            ${user.status}
                        </span>
                    </td>
                    <td style="text-align:right;">
                        <button class="btn btn-secondary" style="padding:6px 12px; font-size:12px;" onclick="openEditUserModal(${JSON.stringify(user).replace(/"/g, '&quot;')})">
                            <i class="fa-solid fa-pen"></i> Edit
                        </button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        // Store active groups in the user modal dropdown selector
        const select = document.getElementById('user-group');
        select.innerHTML = '<option value="">No department assigned</option>';
        groups.forEach(g => {
            const opt = document.createElement('option');
            opt.value = g.id;
            opt.textContent = g.name;
            select.appendChild(opt);
        });

    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * ------------------------------------------------------------------
 * VIEW 5: CONFIGURE DEPARTMENTS (ADMIN ONLY)
 * ------------------------------------------------------------------
 */
async function loadGroups() {
    try {
        const [groups, users] = await Promise.all([
            fetch('api/groups.php?action=list').then(r => r.json()),
            fetch('api/users.php?action=list').then(r => r.json())
        ]);
        
        if (groups.error || users.error) {
            throw new Error(groups.error || users.error);
        }

        const holder = document.getElementById('view-holder');
        holder.innerHTML = `
            <div class="content-panel">
                <div class="panel-header">
                    <h3 class="panel-title">Social Media Departments & Channels</h3>
                    <button class="btn" onclick="openAddGroupModal()"><i class="fa-solid fa-folder-plus"></i> Create Department</button>
                </div>
                
                <div class="data-table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Department Name</th>
                                <th>Mandate / Description</th>
                                <th>Lead SPOC</th>
                                <th style="text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="groups-tbody">
                            <!-- Dynamic rows -->
                        </tbody>
                    </table>
                </div>
            </div>
        `;

        const tbody = document.getElementById('groups-tbody');
        if (groups.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:20px;">No departments configured.</td></tr>';
        } else {
            groups.forEach(group => {
                const tr = document.createElement('tr');
                
                tr.innerHTML = `
                    <td style="font-weight:600; color:#93c5fd;">${group.name}</td>
                    <td style="color:var(--text-secondary); max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${group.description || ''}">${group.description || 'No description.'}</td>
                    <td>
                        ${group.spoc_name ? `
                            <div style="display:flex; align-items:center; gap:8px;">
                                <div class="assignee-badge" style="background:${getRandomColor(group.spoc_id)};">${group.spoc_name.split(' ').map(n=>n[0]).join('')}</div>
                                <span>${group.spoc_name}</span>
                            </div>
                        ` : '<span style="color:var(--text-muted); font-style:italic;">No lead SPOC assigned</span>'}
                    </td>
                    <td style="text-align:right;">
                        <button class="btn btn-secondary" style="padding:6px 12px; font-size:12px;" onclick="openEditGroupModal(${JSON.stringify(group).replace(/"/g, '&quot;')})">
                            <i class="fa-solid fa-pen"></i> Edit
                        </button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        // Store candidate SPOCs inside group spoc dropdown
        const select = document.getElementById('group-spoc');
        select.innerHTML = '<option value="">No SPOC assigned</option>';
        
        // Filter users who can be SPOCs (role is spoc or admin, or even member to promote)
        users.forEach(u => {
            const opt = document.createElement('option');
            opt.value = u.id;
            opt.textContent = `${u.name} (${u.role})`;
            select.appendChild(opt);
        });

    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * ------------------------------------------------------------------
 * TASK ACTIONS & DETAIL MODALS
 * ------------------------------------------------------------------
 */

/**
 * Triggered by Create Task Button
 */
async function openCreateTaskModal() {
    openModal('task-modal');
    document.getElementById('task-modal-title').textContent = 'Assign Social Media Task';
    document.getElementById('task-form-id').value = '';
    
    try {
        const groups = await fetch('api/groups.php?action=list').then(r => r.json());
        const groupSelect = document.getElementById('task-group');
        groupSelect.innerHTML = '<option value="">Select team department...</option>';
        
        groups.forEach(g => {
            const opt = document.createElement('option');
            opt.value = g.id;
            opt.textContent = g.name;
            groupSelect.appendChild(opt);
        });

        // Clear assignee select
        document.getElementById('task-assignee').innerHTML = '<option value="">Select assignee...</option>';
        
        // If SPOC, auto-select their group and populate assignees
        if (CURRENT_USER.role === 'spoc' && CURRENT_USER.group_id) {
            groupSelect.value = CURRENT_USER.group_id;
            groupSelect.disabled = true; // Block switching groups
            loadAssigneesForGroup(CURRENT_USER.group_id);
        } else {
            groupSelect.disabled = false;
        }

    } catch (err) {
        showToast('Failed to load form dependencies', 'error');
    }
}

/**
 * Load users belonging to a group into task assignee select
 */
async function loadAssigneesForGroup(groupId) {
    const assigneeSelect = document.getElementById('task-assignee');
    assigneeSelect.innerHTML = '<option value="">Loading users...</option>';
    
    if (!groupId) {
        assigneeSelect.innerHTML = '<option value="">Select assignee...</option>';
        return;
    }

    try {
        const users = await fetch(`api/users.php?action=list&group_id=${groupId}`).then(r => r.json());
        assigneeSelect.innerHTML = '<option value="">Select assignee...</option>';
        
        users.forEach(u => {
            const opt = document.createElement('option');
            opt.value = u.id;
            opt.textContent = `${u.name} (${u.role})`;
            assigneeSelect.appendChild(opt);
        });
        
        // Add ourselves as option if we are the SPOC or admin assigning the task (even if not strictly a member of the group in user listings)
        if (CURRENT_USER.role === 'admin' || (CURRENT_USER.role === 'spoc' && CURRENT_USER.group_id == groupId)) {
            // Check if we are already in the list
            const alreadyExists = users.some(u => u.id === CURRENT_USER.id);
            if (!alreadyExists) {
                const opt = document.createElement('option');
                opt.value = CURRENT_USER.id;
                opt.textContent = `${CURRENT_USER.name} (Myself - SPOC/Admin)`;
                assigneeSelect.appendChild(opt);
            }
        }

    } catch (err) {
        showToast('Failed to load assignees', 'error');
    }
}

/**
 * Create or Save Task handler
 */
async function saveTask(event) {
    event.preventDefault();
    
    const id = document.getElementById('task-form-id').value;
    const title = document.getElementById('task-title').value.trim();
    const description = document.getElementById('task-desc').value.trim();
    const group_id = document.getElementById('task-group').value;
    const assignee_id = document.getElementById('task-assignee').value;
    const deadline = document.getElementById('task-deadline').value;
    const priority = document.getElementById('task-priority').value;

    const payload = { title, description, group_id, assignee_id, deadline, priority };
    
    try {
        const url = 'api/tasks.php?action=create';
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Failed to save task');
        }
        
        showToast(result.message || 'Task assigned successfully!', 'success');
        closeModal('task-modal');
        
        // Reload active view
        switchView(activeView);

    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * Open Task Details Modal
 */
async function openTaskDetails(taskId) {
    activeTaskId = taskId;
    
    try {
        const tasks = await fetch('api/tasks.php?action=list').then(r => r.json());
        const task = tasks.find(t => t.id === taskId);
        
        if (!task) {
            showToast('Task details could not be found.', 'error');
            return;
        }

        openModal('task-detail-modal');
        
        // Populate static details
        document.getElementById('detail-title').textContent = task.title;
        document.getElementById('detail-desc').textContent = task.description || 'No description criteria provided.';
        document.getElementById('detail-group').textContent = task.group_name;
        document.getElementById('detail-deadline').innerHTML = `<i class="fa-regular fa-clock"></i> ${task.deadline_formatted}`;
        
        // Priority tag style
        const priorityNode = document.getElementById('detail-priority');
        priorityNode.className = `priority-tag ${task.priority}`;
        priorityNode.textContent = task.priority;

        // Assignee avatar
        const initials = task.assignee_name.split(' ').map(n=>n[0]).join('');
        const avatar = document.getElementById('detail-assignee-avatar');
        avatar.style.background = getRandomColor(task.assignee_id);
        avatar.textContent = initials;
        document.getElementById('detail-assignee-name').textContent = task.assignee_name;

        // Status badge
        const badge = document.getElementById('detail-status-badge');
        badge.className = `role-badge ${getRoleColorClassForStatus(task.status)}`;
        badge.textContent = task.status.replace('_', ' ').toUpperCase();

        // Revision notes feedback overlay
        const feedbackBox = document.getElementById('detail-feedback-box');
        if (task.feedback) {
            feedbackBox.classList.remove('hidden');
            document.getElementById('detail-feedback-text').textContent = task.feedback;
        } else {
            feedbackBox.classList.add('hidden');
        }

        // Setup status dropdown visibility
        const statusSelect = document.getElementById('update-status-select');
        statusSelect.value = task.status;
        
        // Access controls for updating status
        const isAssignee = (task.assignee_id === CURRENT_USER.id);
        const isAdmin = (CURRENT_USER.role === 'admin');
        const isGroupSPOC = (CURRENT_USER.role === 'spoc' && CURRENT_USER.group_id === task.group_id);

        if (isAssignee || isAdmin || isGroupSPOC) {
            statusSelect.style.display = 'inline-block';
            
            // Clean/remove option 'completed' for team members
            const completedOpt = statusSelect.querySelector('option[value="completed"]');
            if (completedOpt) {
                if (CURRENT_USER.role === 'member') {
                    completedOpt.style.display = 'none'; // Members must submit for review instead
                } else {
                    completedOpt.style.display = 'block';
                }
            }
        } else {
            statusSelect.style.display = 'none';
        }

        // SPOC & Admin approval panel
        const approvalPanel = document.getElementById('spoc-approval-block');
        if (task.status === 'under_review' && (isAdmin || isGroupSPOC)) {
            approvalPanel.classList.remove('hidden');
            document.getElementById('review-feedback').value = ''; // Reset notes
        } else {
            approvalPanel.classList.add('hidden');
        }

        // Delete button visibility (Admin/SPOC only)
        const deleteBtn = document.getElementById('detail-delete-btn');
        if (isAdmin || isGroupSPOC) {
            deleteBtn.classList.remove('hidden');
        } else {
            deleteBtn.classList.add('hidden');
        }

    } catch (err) {
        showToast('Error loading details', 'error');
    }
}

/**
 * Member status change dispatcher
 */
async function submitStatusUpdate(status) {
    if (!activeTaskId) return;
    
    try {
        const response = await fetch('api/tasks.php?action=update_status', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ task_id: activeTaskId, status })
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Failed to update status');
        }
        
        showToast(result.message || 'Status updated successfully', 'success');
        closeModal('task-detail-modal');
        switchView(activeView);
        
    } catch (err) {
        showToast(err.message, 'error');
        // Revert select option
        openTaskDetails(activeTaskId);
    }
}

/**
 * SPOC / Admin review approval dispatcher
 */
async function approveReview(isApproved) {
    if (!activeTaskId) return;
    
    const decision = isApproved ? 'approve' : 'reject';
    const feedback = document.getElementById('review-feedback').value.trim();
    
    if (!isApproved && !feedback) {
        showToast('Please provide feedback notes explaining the revision criteria.', 'warning');
        return;
    }

    try {
        const response = await fetch('api/tasks.php?action=approve_task', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ task_id: activeTaskId, decision, feedback })
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Review submission failed');
        }
        
        showToast(result.message || 'Review finalized successfully.', 'success');
        closeModal('task-detail-modal');
        switchView(activeView);
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * Task deletion dispatcher
 */
async function deleteActiveTask() {
    if (!activeTaskId || !confirm('Are you absolutely sure you want to delete this campaign task?')) return;
    
    try {
        const response = await fetch('api/tasks.php?action=delete', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ task_id: activeTaskId })
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Failed to delete task');
        }
        
        showToast(result.message || 'Task deleted successfully', 'success');
        closeModal('task-detail-modal');
        switchView(activeView);
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * ------------------------------------------------------------------
 * USER MANAGEMENT CRUD ACTIONS (ADMIN ONLY)
 * ------------------------------------------------------------------
 */
function openAddUserModal() {
    openModal('user-modal');
    document.getElementById('user-modal-title').textContent = 'Register Team Member';
    document.getElementById('user-form-id').value = '';
    document.getElementById('user-password').required = true;
    document.getElementById('user-password').placeholder = 'Choose password';
}

function openEditUserModal(user) {
    openModal('user-modal');
    document.getElementById('user-modal-title').textContent = 'Edit Profile Settings';
    document.getElementById('user-form-id').value = user.id;
    document.getElementById('user-name').value = user.name;
    document.getElementById('user-email').value = user.email;
    document.getElementById('user-password').required = false;
    document.getElementById('user-password').placeholder = 'Leave blank to retain password';
    document.getElementById('user-role-select').value = user.role;
    document.getElementById('user-group').value = user.group_id || '';
    document.getElementById('user-status').value = user.status;
}

async function saveUser(event) {
    event.preventDefault();
    
    const id = document.getElementById('user-form-id').value;
    const name = document.getElementById('user-name').value.trim();
    const email = document.getElementById('user-email').value.trim();
    const password = document.getElementById('user-password').value;
    const role = document.getElementById('user-role-select').value;
    const group_id = document.getElementById('user-group').value;
    const status = document.getElementById('user-status').value;

    const payload = { name, email, role, group_id, status };
    if (password) payload.password = password;
    
    try {
        let url = 'api/users.php?action=create';
        if (id) {
            payload.id = id;
            url = 'api/users.php?action=update';
        }
        
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Failed to save user');
        }
        
        showToast(result.message || 'User saved successfully!', 'success');
        closeModal('user-modal');
        switchView('users');
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * ------------------------------------------------------------------
 * GROUP MANAGEMENT CRUD ACTIONS (ADMIN ONLY)
 * ------------------------------------------------------------------
 */
function openAddGroupModal() {
    openModal('group-modal');
    document.getElementById('group-modal-title').textContent = 'Create Department';
    document.getElementById('group-form-id').value = '';
}

function openEditGroupModal(group) {
    openModal('group-modal');
    document.getElementById('group-modal-title').textContent = 'Configure Department Channels';
    document.getElementById('group-form-id').value = group.id;
    document.getElementById('group-name').value = group.name;
    document.getElementById('group-desc').value = group.description || '';
    document.getElementById('group-spoc').value = group.spoc_id || '';
}

async function saveGroup(event) {
    event.preventDefault();
    
    const id = document.getElementById('group-form-id').value;
    const name = document.getElementById('group-name').value.trim();
    const description = document.getElementById('group-desc').value.trim();
    const spoc_id = document.getElementById('group-spoc').value;

    const payload = { name, description, spoc_id };
    
    try {
        let url = 'api/groups.php?action=create';
        if (id) {
            payload.id = id;
            url = 'api/groups.php?action=update';
        }
        
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.error || 'Failed to save group');
        }
        
        showToast(result.message || 'Department channel saved successfully!', 'success');
        closeModal('group-modal');
        switchView('groups');
        
    } catch (err) {
        showToast(err.message, 'error');
    }
}

/**
 * ------------------------------------------------------------------
 * COLOR AND BADGE UTILITIES
 * ------------------------------------------------------------------
 */
function getRandomColor(id) {
    // Generate harmonious HSL colors based on ID key
    const hue = (id * 137.508) % 360; // Golden ratio color spacing
    return `hsl(${hue}, 60%, 45%)`;
}

function getRoleColorClassForStatus(status) {
    switch(status) {
        case 'todo': return 'member'; // Slate
        case 'in_progress': return 'spoc'; // Blue
        case 'under_review': return 'warning'; // Amber
        case 'completed': return 'success'; // Emerald
        default: return 'member';
    }
}
