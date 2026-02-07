<?php
// /includes/admin-functions.php
require_once __DIR__ . '/auth.php';

function requireAdmin() {
    if (!isLoggedIn() || $_SESSION['user_role'] !== 'admin') {
        header('Location: /dermasafe.com.ua/');
        exit();
    }
}

function getAdminStats() {
    global $db;
    $stats = [];
    
    $stats['users_total'] = $db->getRow("SELECT COUNT(*) as count FROM users")['count'];
    $stats['masters_certified'] = $db->getRow("SELECT COUNT(*) as count FROM users WHERE role='master' AND status='certified'")['count'];
    $stats['studios_certified'] = $db->getRow("SELECT COUNT(*) as count FROM users WHERE role='studio' AND status='certified'")['count'];
    $stats['pending_applications'] = $db->getRow("SELECT COUNT(*) as count FROM applications WHERE status='submitted'")['count'];
    $stats['revenue_today'] = $db->getRow("SELECT SUM(amount) as total FROM payments WHERE DATE(created_at) = CURDATE() AND status='completed'")['total'] ?? 0;
    
    return $stats;
}

// Навигация админки
function renderAdminNav($active = 'dashboard') {
    $navItems = [
        'dashboard' => ['url' => 'index.php', 'icon' => '📊', 'title' => 'Дашборд'],
        'users' => ['url' => 'users.php', 'icon' => '👥', 'title' => 'Користувачі'],
        'questions_master' => ['url' => 'questions_master.php', 'icon' => '❓', 'title' => 'Питання (майстри)'],
        'questions_studio' => ['url' => 'questions_studio.php', 'icon' => '🏢', 'title' => 'Питання (студії)'],
        'applications' => ['url' => 'applications.php', 'icon' => '📋', 'title' => 'Заявки'],
        'certificates' => ['url' => 'certificates.php', 'icon' => '📜', 'title' => 'Сертифікати'],
        'payments' => ['url' => 'payments.php', 'icon' => '💰', 'title' => 'Платежі'],
        'settings' => ['url' => 'settings.php', 'icon' => '⚙️', 'title' => 'Налаштування'],
    ];
    
    echo '<nav class="admin-nav">';
    foreach ($navItems as $key => $item) {
        $activeClass = ($active === $key) ? 'active' : '';
        echo sprintf(
            '<a href="%s" class="%s">%s %s</a>',
            $item['url'],
            $activeClass,
            $item['icon'],
            $item['title']
        );
    }
    echo '</nav>';
}
?>