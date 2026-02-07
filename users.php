<?php
// /admin/users.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/admin-functions.php';
requireAdmin();

$pageTitle = "Керування користувачами";

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = intval($_POST['user_id'] ?? 0);
    
    if ($action === 'change_status' && $userId) {
        $newStatus = $_POST['status'] ?? '';
        $validStatuses = ['active', 'blocked'];
        
        if (in_array($newStatus, $validStatuses)) {
            $db->query("UPDATE users SET status = ? WHERE id = ?", [$newStatus, $userId]);
            $_SESSION['admin_message'] = ['type' => 'success', 'text' => 'Статус користувача оновлено.'];
        }
    } elseif ($action === 'delete' && $userId) {
        // Мягкое удаление
        $db->query("UPDATE users SET deleted_at = NOW() WHERE id = ?", [$userId]);
        $_SESSION['admin_message'] = ['type' => 'success', 'text' => 'Користувача видалено.'];
    }
    
    header("Location: users.php");
    exit();
}

// Получение пользователей с пагинацией
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

$search = $_GET['search'] ?? '';
$roleFilter = $_GET['role'] ?? '';

$whereClauses = ["deleted_at IS NULL"];
$params = [];

if ($search) {
    $whereClauses[] = "(email LIKE ? OR full_name LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

if ($roleFilter && in_array($roleFilter, ['admin', 'master', 'studio'])) {
    $whereClauses[] = "role = ?";
    $params[] = $roleFilter;
}

$whereSQL = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

$totalUsers = $db->getRow("SELECT COUNT(*) as count FROM users $whereSQL", $params)['count'];
$totalPages = ceil($totalUsers / $limit);

$paramsLimit = array_merge($params, [$limit, $offset]);
$users = $db->getRows("SELECT * FROM users $whereSQL ORDER BY created_at DESC LIMIT ? OFFSET ?", $paramsLimit);

?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <link rel="stylesheet" href="/dermasafe.com.ua/assets/css/style.css">
    <style>
        .filters { background: white; padding: 20px; border-radius: 10px; margin-bottom: 20px; display: flex; gap: 15px; flex-wrap: wrap; }
        .filters input, .filters select { padding: 10px; border: 1px solid #ddd; border-radius: 5px; }
        .filters button { background: #42947b; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; }
        .users-table { width: 100%; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .users-table th, .users-table td { padding: 15px; text-align: left; border-bottom: 1px solid #eee; }
        .users-table th { background: #f8f9fa; font-weight: 600; }
        .status-active { color: #27ae60; }
        .status-blocked { color: #e74c3c; }
        .pagination { display: flex; gap: 10px; justify-content: center; margin-top: 30px; }
        .pagination a { padding: 8px 15px; background: white; border-radius: 5px; text-decoration: none; color: #42947b; }
        .pagination a.active { background: #42947b; color: white; }
        .action-buttons { display: flex; gap: 10px; }
        .btn { padding: 8px 15px; border-radius: 5px; border: none; cursor: pointer; font-size: 0.9em; }
        .btn-edit { background: #3498db; color: white; }
        .btn-delete { background: #e74c3c; color: white; }
    </style>
</head>
<body>
    <?php 
    $activePage = 'users';
    include __DIR__ . '/includes/admin-header.php'; 
    ?>
    
    <div class="admin-content">
        <h1><?php echo $pageTitle; ?></h1>
        
        <?php if (isset($_SESSION['admin_message'])): ?>
            <div class="message message-<?php echo $_SESSION['admin_message']['type']; ?>">
                <?php echo $_SESSION['admin_message']['text']; ?>
            </div>
            <?php unset($_SESSION['admin_message']); ?>
        <?php endif; ?>
        
        <div class="filters">
            <form method="GET" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: center;">
                <input type="text" name="search" placeholder="Пошук по email або імені" value="<?php echo htmlspecialchars($search); ?>">
                <select name="role">
                    <option value="">Всі ролі</option>
                    <option value="admin" <?php echo $roleFilter === 'admin' ? 'selected' : ''; ?>>Адмін</option>
                    <option value="master" <?php echo $roleFilter === 'master' ? 'selected' : ''; ?>>Майстер</option>
                    <option value="studio" <?php echo $roleFilter === 'studio' ? 'selected' : ''; ?>>Студія</option>
                </select>
                <button type="submit">Пошук</button>
                <a href="users.php" style="color: #7f8c8d;">Скинути</a>
            </form>
        </div>
        
        <div class="users-table-container">
            <table class="users-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Email</th>
                        <th>Ім'я/Назва</th>
                        <th>Роль</th>
                        <th>Статус</th>
                        <th>Дата реєстрації</th>
                        <th>Дії</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo $user['id']; ?></td>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                        <td><?php echo htmlspecialchars($user['full_name'] ?? $user['studio_name'] ?? '—'); ?></td>
                        <td>
                            <?php 
                            $roleLabels = [
                                'admin' => 'Адмін',
                                'master' => 'Майстер',
                                'studio' => 'Студія'
                            ];
                            echo $roleLabels[$user['role']] ?? $user['role'];
                            ?>
                        </td>
                        <td>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                <input type="hidden" name="action" value="change_status">
                                <select name="status" onchange="this.form.submit()" style="padding: 5px; border-radius: 3px;">
                                    <option value="active" <?php echo ($user['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Активний</option>
                                    <option value="blocked" <?php echo ($user['status'] ?? 'active') === 'blocked' ? 'selected' : ''; ?>>Заблокований</option>
                                </select>
                            </form>
                        </td>
                        <td><?php echo date('d.m.Y', strtotime($user['created_at'])); ?></td>
                        <td class="action-buttons">
                            <a href="?view=<?php echo $user['id']; ?>" class="btn btn-edit">Перегляд</a>
                            <form method="POST" onsubmit="return confirm('Видалити цього користувача?');" style="display: inline;">
                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                <input type="hidden" name="action" value="delete">
                                <button type="submit" class="btn btn-delete">Видалити</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="?page=<?php echo $i; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?><?php echo $roleFilter ? '&role=' . $roleFilter : ''; ?>"
                   class="<?php echo $i == $page ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>