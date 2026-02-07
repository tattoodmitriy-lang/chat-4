<?php
// /admin/certificates.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/admin-functions.php';
requireAdmin();

$pageTitle = "Керування сертифікатами";

// Обробка дій
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        die('Невалідний CSRF токен');
    }
    
    $action = $_POST['action'] ?? '';
    $certificateId = intval($_POST['certificate_id'] ?? 0);
    
    if ($certificateId && in_array($action, ['suspend', 'revoke', 'activate'])) {
        $newStatus = str_replace(['suspend', 'revoke', 'activate'], ['suspended', 'revoked', 'valid'], $action);
        $reason = trim($_POST['reason'] ?? '');
        
        // Оновлюємо статус сертифіката
        $db->query("UPDATE certificates SET status = ?, updated_at = NOW() WHERE id = ?", 
                  [$newStatus, $certificateId]);
        
        // Додаємо запис в історію
        $cert = $db->getRow("SELECT user_id, certificate_number FROM certificates WHERE id = ?", [$certificateId]);
        if ($cert) {
            $db->query("INSERT INTO certificate_history (certificate_id, user_id, action, reason, admin_id) 
                       VALUES (?, ?, ?, ?, ?)", 
                      [$certificateId, $cert['user_id'], $action, $reason, $_SESSION['user_id']]);
            
            // Відправляємо email користувачу
            $user = $db->getRow("SELECT email, full_name FROM users WHERE id = ?", [$cert['user_id']]);
            if ($user) {
                $statusMessages = [
                    'suspended' => 'призупинено',
                    'revoked' => 'анульовано',
                    'valid' => 'активовано'
                ];
                
                $to = $user['email'];
                $subject = "Статус вашого сертифіката DERMASAFE змінено";
                $message = "Шановний(а) " . ($user['full_name'] ?: 'користувач') . ",\n\n";
                $message .= "Статус вашого сертифіката №" . $cert['certificate_number'] . " було " . 
                           ($statusMessages[$newStatus] ?? 'змінено') . ".\n";
                if ($reason) {
                    $message .= "Причина: " . $reason . "\n";
                }
                $message .= "\nДетальніше ви можете перевірити у своєму кабінеті.\n\n";
                $message .= "З повагою,\nКоманда DERMASAFE";
                $headers = "From: no-reply@dermasafe.com.ua\r\n";
                @mail($to, $subject, $message, $headers);
            }
        }
        
        $_SESSION['admin_message'] = ['type' => 'success', 'text' => 'Статус сертифіката оновлено!'];
        header("Location: certificates.php");
        exit();
    }
}

// Фільтри
$statusFilter = $_GET['status'] ?? '';
$typeFilter = $_GET['type'] ?? '';
$search = $_GET['search'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$where = ["c.id IS NOT NULL"];
$params = [];

if (in_array($statusFilter, ['valid', 'suspended', 'revoked'])) {
    $where[] = "c.status = ?";
    $params[] = $statusFilter;
}

if (in_array($typeFilter, ['master', 'studio'])) {
    $where[] = "c.type = ?";
    $params[] = $typeFilter;
}

if ($search) {
    $where[] = "(c.certificate_number LIKE ? OR u.email LIKE ? OR u.full_name LIKE ? OR u.studio_name LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

if ($dateFrom) {
    $where[] = "DATE(c.issued_at) >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $where[] = "DATE(c.issued_at) <= ?";
    $params[] = $dateTo;
}

$whereSQL = implode(" AND ", $where);

// Пагінація
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$total = $db->getRow("
    SELECT COUNT(*) as count 
    FROM certificates c
    LEFT JOIN users u ON c.user_id = u.id
    WHERE $whereSQL
", $params)['count'];
$totalPages = ceil($total / $perPage);

$paramsPaginated = array_merge($params, [$perPage, $offset]);
$certificates = $db->getRows("
    SELECT c.*, 
           u.email, 
           u.full_name, 
           u.studio_name,
           u.city,
           u.country,
           u.role,
           e.score as exam_score,
           e.passed as exam_passed
    FROM certificates c
    LEFT JOIN users u ON c.user_id = u.id
    LEFT JOIN exam_attempts e ON c.user_id = e.user_id AND e.passed = 1
    WHERE $whereSQL
    ORDER BY c.issued_at DESC
    LIMIT ? OFFSET ?
", $paramsPaginated);

// Статистика
$stats = $db->getRows("
    SELECT 
        status,
        COUNT(*) as count,
        type
    FROM certificates
    GROUP BY status, type
    ORDER BY status
");

$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | DERMASAFE Admin</title>
    <link rel="stylesheet" href="/dermasafe.com.ua/assets/css/style.css">
    <style>
        .admin-container { display: flex; min-height: 100vh; }
        .admin-sidebar { width: 250px; background: #2c3e50; color: white; padding: 20px; }
        .admin-content { flex: 1; padding: 30px; background: #f5f6fa; }
        .admin-nav { display: flex; flex-direction: column; gap: 10px; }
        .admin-nav a { color: #ecf0f1; text-decoration: none; padding: 12px 15px; border-radius: 5px; transition: 0.3s; }
        .admin-nav a:hover, .admin-nav a.active { background: #34495e; }
        
        .stats-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin: 20px 0; }
        .stat-card { background: white; padding: 20px; border-radius: 8px; text-align: center; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .stat-number { font-size: 2em; font-weight: bold; margin: 10px 0; }
        .stat-valid { color: #28a745; }
        .stat-suspended { color: #ffc107; }
        .stat-revoked { color: #dc3545; }
        .stat-label { font-size: 0.9em; color: #666; }
        
        .filters { background: white; padding: 20px; border-radius: 10px; margin: 20px 0; }
        .filter-row { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 15px; align-items: flex-end; }
        .filter-group { flex: 1; min-width: 200px; }
        .filter-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #333; }
        .filter-control { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; }
        
        .certificates-table { width: 100%; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin: 20px 0; }
        .certificates-table th, .certificates-table td { padding: 15px; border-bottom: 1px solid #eee; text-align: left; }
        .certificates-table th { background: #f8f9fa; font-weight: 600; position: sticky; top: 0; }
        .certificates-table tr:hover { background: #f9f9f9; }
        
        .badge { display: inline-block; padding: 5px 12px; border-radius: 20px; font-size: 0.85em; font-weight: 500; }
        .badge-valid { background: #d4edda; color: #155724; }
        .badge-suspended { background: #fff3cd; color: #856404; }
        .badge-revoked { background: #f8d7da; color: #721c24; }
        .badge-master { background: #cce5ff; color: #004085; }
        .badge-studio { background: #d1ecf1; color: #0c5460; }
        
        .cert-number { font-family: monospace; font-weight: bold; color: #42947b; }
        .action-buttons { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn { padding: 6px 12px; border-radius: 4px; border: none; cursor: pointer; font-weight: 500; font-size: 0.85em; }
        .btn-view { background: #17a2b8; color: white; }
        .btn-suspend { background: #ffc107; color: #212529; }
        .btn-revoke { background: #dc3545; color: white; }
        .btn-activate { background: #28a745; color: white; }
        .btn-qr { background: #6f42c1; color: white; }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; }
        .modal-content { background: white; width: 90%; max-width: 500px; margin: 100px auto; padding: 30px; border-radius: 10px; }
        .modal h3 { margin-top: 0; color: #2c3e50; }
        .modal textarea { width: 100%; min-height: 100px; padding: 10px; border: 1px solid #ddd; border-radius: 5px; margin: 15px 0; }
        .modal-actions { display: flex; gap: 15px; justify-content: flex-end; margin-top: 20px; }
        
        .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 30px; }
        .pagination a { padding: 8px 15px; background: white; border-radius: 5px; text-decoration: none; color: #42947b; border: 1px solid #ddd; }
        .pagination a.active { background: #42947b; color: white; border-color: #42947b; }
        
        .empty-state { text-align: center; padding: 50px 20px; color: #666; }
        .empty-state i { font-size: 3em; margin-bottom: 20px; opacity: 0.5; }
        
        .status-dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 8px; }
        .dot-valid { background: #28a745; }
        .dot-suspended { background: #ffc107; }
        .dot-revoked { background: #dc3545; }
        
        @media (max-width: 768px) {
            .admin-container { flex-direction: column; }
            .admin-sidebar { width: 100%; }
            .certificates-table { font-size: 0.9em; }
            .certificates-table th, .certificates-table td { padding: 10px; }
            .action-buttons { flex-direction: column; }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-sidebar">
            <h2 style="margin-bottom: 30px;">DERMASAFE Admin</h2>
            <?php 
            $navItems = [
                'dashboard' => ['url' => 'index.php', 'icon' => '📊', 'title' => 'Дашборд'],
                'users' => ['url' => 'users.php', 'icon' => '👥', 'title' => 'Користувачі'],
                'questions_master' => ['url' => 'questions_master.php', 'icon' => '❓', 'title' => 'Питання (майстри)'],
                'questions_studio' => ['url' => 'questions_studio.php', 'icon' => '🏢', 'title' => 'Питання (студії)'],
                'applications' => ['url' => 'applications.php', 'icon' => '📋', 'title' => 'Заявки'],
                'certificates' => ['url' => 'certificates.php', 'icon' => '📜', 'title' => 'Сертифікати', 'active' => true],
                'payments' => ['url' => 'payments.php', 'icon' => '💰', 'title' => 'Платежі'],
                'settings' => ['url' => 'settings.php', 'icon' => '⚙️', 'title' => 'Налаштування'],
            ];
            
            echo '<nav class="admin-nav">';
            foreach ($navItems as $key => $item) {
                $activeClass = isset($item['active']) ? 'active' : '';
                echo sprintf(
                    '<a href="%s" class="%s">%s %s</a>',
                    $item['url'],
                    $activeClass,
                    $item['icon'],
                    $item['title']
                );
            }
            echo '</nav>';
            ?>
            <div style="margin-top: auto; padding-top: 30px; font-size: 0.9em; color: #95a5a6;">
                <p>Адмін: <?php echo htmlspecialchars($_SESSION['user_email']); ?></p>
                <a href="/dermasafe.com.ua/includes/logout.php" style="color: #e74c3c;">Вийти</a>
            </div>
        </div>
        
        <div class="admin-content">
            <h1><?php echo $pageTitle; ?></h1>
            
            <?php if (isset($_SESSION['admin_message'])): ?>
                <div style="padding: 15px; background: #d4edda; color: #155724; border-radius: 5px; margin: 20px 0;">
                    <?php echo $_SESSION['admin_message']['text']; ?>
                </div>
                <?php unset($_SESSION['admin_message']); ?>
            <?php endif; ?>
            
            <!-- Статистика -->
            <div class="stats-cards">
                <?php 
                $statusCounts = [
                    'valid' => 0,
                    'suspended' => 0,
                    'revoked' => 0
                ];
                
                foreach ($stats as $stat) {
                    if (isset($statusCounts[$stat['status']])) {
                        $statusCounts[$stat['status']] += $stat['count'];
                    }
                }
                
                $totalCerts = array_sum($statusCounts);
                ?>
                
                <div class="stat-card">
                    <div class="stat-label">Дійсні сертифікати</div>
                    <div class="stat-number stat-valid"><?php echo $statusCounts['valid']; ?></div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-label">Призупинені</div>
                    <div class="stat-number stat-suspended"><?php echo $statusCounts['suspended']; ?></div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-label">Анульовані</div>
                    <div class="stat-number stat-revoked"><?php echo $statusCounts['revoked']; ?></div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-label">Всього</div>
                    <div class="stat-number"><?php echo $totalCerts; ?></div>
                </div>
            </div>
            
            <!-- Фільтри -->
            <div class="filters">
                <form method="GET">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label>Статус сертифіката</label>
                            <select name="status" class="filter-control">
                                <option value="">Всі статуси</option>
                                <option value="valid" <?php echo $statusFilter === 'valid' ? 'selected' : ''; ?>>Дійсні</option>
                                <option value="suspended" <?php echo $statusFilter === 'suspended' ? 'selected' : ''; ?>>Призупинені</option>
                                <option value="revoked" <?php echo $statusFilter === 'revoked' ? 'selected' : ''; ?>>Анульовані</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Тип сертифікації</label>
                            <select name="type" class="filter-control">
                                <option value="">Всі типи</option>
                                <option value="master" <?php echo $typeFilter === 'master' ? 'selected' : ''; ?>>Тату-майстер</option>
                                <option value="studio" <?php echo $typeFilter === 'studio' ? 'selected' : ''; ?>>Тату-студія</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Пошук (№, email, ім'я)</label>
                            <input type="text" name="search" class="filter-control" value="<?php echo htmlspecialchars($search); ?>" 
                                   placeholder="DS-XXXXXX або email...">
                        </div>
                    </div>
                    
                    <div class="filter-row">
                        <div class="filter-group">
                            <label>Від дати видачі</label>
                            <input type="date" name="date_from" class="filter-control" value="<?php echo htmlspecialchars($dateFrom); ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label>До дати видачі</label>
                            <input type="date" name="date_to" class="filter-control" value="<?php echo htmlspecialchars($dateTo); ?>">
                        </div>
                        
                        <div class="filter-group" style="flex: 0 0 auto;">
                            <label>&nbsp;</label>
                            <div style="display: flex; gap: 10px;">
                                <button type="submit" style="background: #42947b; color: white; border: none; padding: 10px 25px; border-radius: 5px; cursor: pointer;">
                                    Застосувати
                                </button>
                                <a href="certificates.php" style="padding: 10px 25px; color: #666; text-decoration: none; border: 1px solid #ddd; border-radius: 5px;">
                                    Скинути
                                </a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Таблиця сертифікатів -->
            <?php if (empty($certificates)): ?>
                <div class="empty-state">
                    <div style="font-size: 3em; margin-bottom: 20px; opacity: 0.5;">📜</div>
                    <h3>Сертифікатів не знайдено</h3>
                    <p>За вашими критеріями пошуку немає сертифікатів.</p>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="certificates-table">
                        <thead>
                            <tr>
                                <th>№ Сертифіката</th>
                                <th>Власник</th>
                                <th>Тип</th>
                                <th>Дата видачі</th>
                                <th>Статус</th>
                                <th>Екзамен</th>
                                <th>Дії</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($certificates as $cert): ?>
                            <tr>
                                <td>
                                    <div class="cert-number"><?php echo htmlspecialchars($cert['certificate_number']); ?></div>
                                    <div style="font-size: 0.8em; color: #888;">
                                        ID: <?php echo $cert['id']; ?>
                                    </div>
                                </td>
                                <td>
                                    <div><strong><?php echo htmlspecialchars($cert['email']); ?></strong></div>
                                    <div style="font-size: 0.9em; color: #666;">
                                        <?php 
                                        $name = $cert['full_name'] ?: $cert['studio_name'];
                                        echo $name ? htmlspecialchars($name) : '—';
                                        ?>
                                    </div>
                                    <?php if ($cert['city']): ?>
                                        <div style="font-size: 0.8em; color: #888;"><?php echo htmlspecialchars($cert['city']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $cert['type']; ?>">
                                        <?php echo $cert['type'] === 'master' ? 'Майстер' : 'Студія'; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo date('d.m.Y', strtotime($cert['issued_at'])); ?><br>
                                    <small style="color: #888;">
                                        <?php 
                                        $issuedDate = new DateTime($cert['issued_at']);
                                        $now = new DateTime();
                                        $interval = $issuedDate->diff($now);
                                        echo $interval->format('%a днів тому');
                                        ?>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $cert['status']; ?>">
                                        <span class="status-dot dot-<?php echo $cert['status']; ?>"></span>
                                        <?php 
                                        $statusLabels = [
                                            'valid' => 'Дійсний',
                                            'suspended' => 'Призупинений',
                                            'revoked' => 'Анульований'
                                        ];
                                        echo $statusLabels[$cert['status']] ?? $cert['status'];
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($cert['exam_passed']): ?>
                                        <span style="color: #28a745;">✅ <?php echo $cert['exam_score']; ?>/40</span>
                                    <?php else: ?>
                                        <span style="color: #dc3545;">❌ Не складено</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-view" onclick="viewCertificate(<?php echo $cert['id']; ?>)">
                                            Перегляд
                                        </button>
                                        
                                        <a href="/dermasafe.com.ua/verify.php?code=<?php echo urlencode($cert['certificate_number']); ?>" 
                                           target="_blank" class="btn btn-qr">
                                            QR
                                        </a>
                                        
                                        <?php if ($cert['status'] === 'valid'): ?>
                                            <button class="btn btn-suspend" onclick="showSuspendModal(<?php echo $cert['id']; ?>, '<?php echo htmlspecialchars($cert['certificate_number']); ?>')">
                                                Призупинити
                                            </button>
                                            <button class="btn btn-revoke" onclick="showRevokeModal(<?php echo $cert['id']; ?>, '<?php echo htmlspecialchars($cert['certificate_number']); ?>')">
                                                Анулювати
                                            </button>
                                        <?php elseif ($cert['status'] === 'suspended'): ?>
                                            <button class="btn btn-activate" onclick="showActivateModal(<?php echo $cert['id']; ?>, '<?php echo htmlspecialchars($cert['certificate_number']); ?>')">
                                                Активувати
                                            </button>
                                            <button class="btn btn-revoke" onclick="showRevokeModal(<?php echo $cert['id']; ?>, '<?php echo htmlspecialchars($cert['certificate_number']); ?>')">
                                                Анулювати
                                            </button>
                                        <?php elseif ($cert['status'] === 'revoked'): ?>
                                            <button class="btn btn-activate" onclick="showActivateModal(<?php echo $cert['id']; ?>, '<?php echo htmlspecialchars($cert['certificate_number']); ?>')">
                                                Активувати
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Пагінація -->
                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php 
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    
                    if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>&status=<?php echo $statusFilter; ?>&type=<?php echo $typeFilter; ?>&search=<?php echo urlencode($search); ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>">‹</a>
                    <?php endif;
                    
                    for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a href="?page=<?php echo $i; ?>&status=<?php echo $statusFilter; ?>&type=<?php echo $typeFilter; ?>&search=<?php echo urlencode($search); ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>"
                           class="<?php echo $i == $page ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor;
                    
                    if ($page < $totalPages): ?>
                        <a href="?page=<?php echo $page + 1; ?>&status=<?php echo $statusFilter; ?>&type=<?php echo $typeFilter; ?>&search=<?php echo urlencode($search); ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>">›</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Модальне вікно призупинення -->
    <div id="suspendModal" class="modal">
        <div class="modal-content">
            <h3>Призупинити сертифікат</h3>
            <p>Ви впевнені, що хочете призупинити сертифікат <strong id="suspendCertNumber"></strong>?</p>
            <form id="suspendForm" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="suspend">
                <input type="hidden" name="certificate_id" id="suspendCertId">
                
                <label for="suspendReason">Причина призупинення (обов'язково):</label>
                <textarea id="suspendReason" name="reason" placeholder="Вкажіть причину призупинення..." required></textarea>
                
                <div class="modal-actions">
                    <button type="submit" class="btn btn-suspend">Так, призупинити</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('suspendModal')">Скасувати</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Модальне вікно анулювання -->
    <div id="revokeModal" class="modal">
        <div class="modal-content">
            <h3>Анулювати сертифікат</h3>
            <p>Ви впевнені, що хочете анулювати сертифікат <strong id="revokeCertNumber"></strong>?</p>
            <p style="color: #dc3545; font-size: 0.9em;">⚠️ Ця дія є незворотною. Сертифікат буде позначений як анульований у всіх системах.</p>
            <form id="revokeForm" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="revoke">
                <input type="hidden" name="certificate_id" id="revokeCertId">
                
                <label for="revokeReason">Причина анулювання (обов'язково):</label>
                <textarea id="revokeReason" name="reason" placeholder="Вкажіть причину анулювання..." required></textarea>
                
                <div class="modal-actions">
                    <button type="submit" class="btn btn-revoke">Так, анулювати</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('revokeModal')">Скасувати</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Модальне вікно активації -->
    <div id="activateModal" class="modal">
        <div class="modal-content">
            <h3>Активувати сертифікат</h3>
            <p>Ви впевнені, що хочете активувати сертифікат <strong id="activateCertNumber"></strong>?</p>
            <form id="activateForm" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="activate">
                <input type="hidden" name="certificate_id" id="activateCertId">
                
                <label for="activateReason">Коментар (необов'язково):</label>
                <textarea id="activateReason" name="reason" placeholder="Можете залишити коментар..."></textarea>
                
                <div class="modal-actions">
                    <button type="submit" class="btn btn-activate">Так, активувати</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('activateModal')">Скасувати</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Модальне вікно перегляду -->
    <div id="viewModal" class="modal">
        <div class="modal-content" style="max-width: 800px; max-height: 90vh; overflow-y: auto;">
            <h3>Детальна інформація про сертифікат</h3>
            <div id="viewModalContent">
                <!-- Тут буде завантажений контент -->
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeModal('viewModal')">Закрити</button>
            </div>
        </div>
    </div>
    
    <script>
        function showSuspendModal(certId, certNumber) {
            document.getElementById('suspendCertId').value = certId;
            document.getElementById('suspendCertNumber').textContent = certNumber;
            document.getElementById('suspendModal').style.display = 'block';
        }
        
        function showRevokeModal(certId, certNumber) {
            document.getElementById('revokeCertId').value = certId;
            document.getElementById('revokeCertNumber').textContent = certNumber;
            document.getElementById('revokeModal').style.display = 'block';
        }
        
        function showActivateModal(certId, certNumber) {
            document.getElementById('activateCertId').value = certId;
            document.getElementById('activateCertNumber').textContent = certNumber;
            document.getElementById('activateModal').style.display = 'block';
        }
        
        function viewCertificate(certId) {
            // Завантажуємо деталі сертифіката через AJAX
            fetch(`/dermasafe.com.ua/admin/ajax/get-certificate.php?id=${certId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('viewModalContent').innerHTML = html;
                    document.getElementById('viewModal').style.display = 'block';
                })
                .catch(error => {
                    document.getElementById('viewModalContent').innerHTML = '<p style="color: #dc3545;">Помилка завантаження даних</p>';
                    document.getElementById('viewModal').style.display = 'block';
                });
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            // Очищаємо форми
            const forms = document.querySelectorAll('#' + modalId + ' form');
            forms.forEach(form => form.reset());
        }
        
        // Закриття модальних вікон при кліку поза ними
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
        
        // Автоматичне закриття повідомлення про успіх
        setTimeout(() => {
            const message = document.querySelector('[style*="background: #d4edda"]');
            if (message) {
                message.style.display = 'none';
            }
        }, 5000);
    </script>
</body>
</html>