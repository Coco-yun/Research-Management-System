<?php
return [
    'admin' => [
        'dashboard.view', 'projects.view', 'projects.edit', 'achievements.view', 'achievements.edit',
        'researchers.view', 'funds.view', 'approvals.view', 'approvals.decide',
        'announcements.view', 'announcements.edit', 'notifications.view', 'todos.manage', 'admin.manage'
    ],
    'secretary' => [
        'dashboard.view', 'projects.view', 'projects.edit', 'achievements.view', 'achievements.edit',
        'researchers.view', 'funds.view', 'approvals.view', 'approvals.decide',
        'announcements.view', 'announcements.edit', 'notifications.view', 'todos.manage'
    ],
    'researcher' => [
        'dashboard.view', 'projects.view', 'achievements.view', 'researchers.view',
        'funds.view', 'approvals.view', 'announcements.view', 'notifications.view', 'todos.manage'
    ]
];
