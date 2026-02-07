<?php
// /admin/ajax/get-application.php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/admin-functions.php';

// Тільки для адміністраторів
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    die('Доступ заборонено');
}

$appId = intval($_GET['id'] ?? 0);
if (!$appId) {
    die('Не вказано ID заявки');
}

$application = $db->getRow("
    SELECT a.*, 
           u.email, 
           u.phone,
           u.full_name, 
           u.studio_name,
           u.city,
           u.country,
           u.created_at as user_created,
           p.amount as payment_amount,
           p.status as payment_status,
           p.created_at as payment_date,
           p.method as payment_method
    FROM applications a
    LEFT JOIN users u ON a.user_id = u.id
    LEFT JOIN payments p ON a.user_id = p.user_id AND p.status = 'completed'
    WHERE a.id = ?
", [$appId]);

if (!$application) {
    echo '<p style="color: #dc3545;">Заявку не знайдено</p>';
    exit;
}

// Отримуємо історію статусів
$statusHistory = $db->getRows("
    SELECT status, created_at, notes 
    FROM application_history 
    WHERE application_id = ? 
    ORDER BY created_at DESC
", [$appId]);

// Отримуємо дані про іспит, якщо є
$examData = $db->getRow("
    SELECT score, passed, started_at, finished_at 
    FROM exam_attempts 
    WHERE user_id = ? 
    ORDER BY finished_at DESC 
    LIMIT 1
", [$application['user_id']]);

// Отримуємо дані про сертифікат, якщо є
$certificateData = $db->getRow("
    SELECT certificate_number, status, issued_at, expires_at 
    FROM certificates 
    WHERE user_id = ? 
    ORDER BY issued_at DESC 
    LIMIT 1
", [$application['user_id']]);

// Форматуємо дані для відображення
function formatDate($date) {
    if (!$date || $date == '0000-00-00 00:00:00') return '—';
    return date('d.m.Y H:i', strtotime($date));
}

$typeLabel = $application['type'] === 'master' ? 'Тату-майстер' : 'Тату-студія';
$statusLabels = [
    'pending' => ['На розгляді', '#ffc107'],
    'approved' => ['Схвалено', '#28a745'],
    'rejected' => ['Відхилено', '#dc3545']
];
$statusInfo = $statusLabels[$application['status']] ?? ['Невідомо', '#6c757d'];
?>
<div style="font-family: Arial, sans-serif; line-height: 1.6;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 30px;">
        <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
            <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Основна інформація</h4>
            <p><strong>ID заявки:</strong> #<?php echo str_pad($application['id'], 5, '0', STR_PAD_LEFT); ?></p>
            <p><strong>Тип сертифікації:</strong> <?php echo $typeLabel; ?></p>
            <p><strong>Статус:</strong> 
                <span style="background: <?php echo $statusInfo[1]; ?>; color: white; padding: 3px 10px; border-radius: 15px; font-size: 0.9em;">
                    <?php echo $statusInfo[0]; ?>
                </span>
            </p>
            <p><strong>Дата подачі:</strong> <?php echo formatDate($application['submitted_at']); ?></p>
            <p><strong>Дата розгляду:</strong> <?php echo formatDate($application['reviewed_at']); ?></p>
            <?php if ($application['notes']): ?>
                <p><strong>Коментар адміністратора:</strong><br>
                <em><?php echo htmlspecialchars($application['notes']); ?></em></p>
            <?php endif; ?>
        </div>
        
        <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
            <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Дані користувача</h4>
            <p><strong>Email:</strong> <?php echo htmlspecialchars($application['email']); ?></p>
            <?php if ($application['phone']): ?>
                <p><strong>Телефон:</strong> <?php echo htmlspecialchars($application['phone']); ?></p>
            <?php endif; ?>
            <p><strong>ПІБ / Назва:</strong> 
                <?php 
                $name = $application['full_name'] ?: $application['studio_name'];
                echo $name ? htmlspecialchars($name) : '—';
                ?>
            </p>
            <p><strong>Місто/Країна:</strong> 
                <?php echo htmlspecialchars($application['city'] ? $application['city'] . ', ' . $application['country'] : '—'); ?>
            </p>
            <p><strong>Дата реєстрації:</strong> <?php echo formatDate($application['user_created']); ?></p>
        </div>
        
        <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
            <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Фінансова інформація</h4>
            <p><strong>Статус оплати:</strong> 
                <?php if ($application['payment_status'] === 'completed'): ?>
                    <span style="color: #28a745;">✅ Оплачено</span>
                <?php else: ?>
                    <span style="color: #dc3545;">❌ Не оплачено</span>
                <?php endif; ?>
            </p>
            
            <?php if ($application['payment_status'] === 'completed'): ?>
                <p><strong>Сума:</strong> <?php echo number_format($application['payment_amount'], 0); ?> грн</p>
                <p><strong>Метод оплати:</strong> <?php echo htmlspecialchars($application['payment_method'] ?? 'Невідомо'); ?></p>
                <p><strong>Дата оплати:</strong> <?php echo formatDate($application['payment_date']); ?></p>
            <?php endif; ?>
            
            <?php if ($examData): ?>
                <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #dee2e6;">
                    <p><strong>Результат іспиту:</strong> 
                        <?php if ($examData['passed']): ?>
                            <span style="color: #28a745;">✅ Складено (<?php echo $examData['score']; ?>/40)</span>
                        <?php else: ?>
                            <span style="color: #dc3545;">❌ Не складено (<?php echo $examData['score']; ?>/40)</span>
                        <?php endif; ?>
                    </p>
                    <p><strong>Дата іспиту:</strong> <?php echo formatDate($examData['finished_at']); ?></p>
                </div>
            <?php endif; ?>
            
            <?php if ($certificateData): ?>
                <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #dee2e6;">
                    <p><strong>Сертифікат:</strong> <?php echo htmlspecialchars($certificateData['certificate_number']); ?></p>
                    <p><strong>Статус сертифіката:</strong> 
                        <?php 
                        $certStatusColors = [
                            'valid' => '#28a745',
                            'suspended' => '#ffc107',
                            'revoked' => '#dc3545'
                        ];
                        $certStatus = $certificateData['status'] ?? 'valid';
                        ?>
                        <span style="color: <?php echo $certStatusColors[$certStatus] ?? '#6c757d'; ?>;">
                            <?php 
                            $certLabels = [
                                'valid' => 'Дійсний',
                                'suspended' => 'Призупинений',
                                'revoked' => 'Анульований'
                            ];
                            echo $certLabels[$certStatus] ?? $certStatus;
                            ?>
                        </span>
                    </p>
                    <p><strong>Дата видачі:</strong> <?php echo formatDate($certificateData['issued_at']); ?></p>
                    <?php if ($certificateData['expires_at']): ?>
                        <p><strong>Дійсний до:</strong> <?php echo formatDate($certificateData['expires_at']); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <?php if (!empty($statusHistory)): ?>
    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin-top: 20px;">
        <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Історія статусів</h4>
        <div style="max-height: 200px; overflow-y: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #e9ecef;">
                        <th style="padding: 10px; text-align: left; border-bottom: 1px solid #dee2e6;">Дата</th>
                        <th style="padding: 10px; text-align: left; border-bottom: 1px solid #dee2e6;">Статус</th>
                        <th style="padding: 10px; text-align: left; border-bottom: 1px solid #dee2e6;">Коментар</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($statusHistory as $history): ?>
                    <tr>
                        <td style="padding: 10px; border-bottom: 1px solid #dee2e6;"><?php echo formatDate($history['created_at']); ?></td>
                        <td style="padding: 10px; border-bottom: 1px solid #dee2e6;">
                            <?php 
                            $historyStatusInfo = $statusLabels[$history['status']] ?? ['Невідомо', '#6c757d'];
                            ?>
                            <span style="background: <?php echo $historyStatusInfo[1]; ?>; color: white; padding: 2px 8px; border-radius: 12px; font-size: 0.85em;">
                                <?php echo $historyStatusInfo[0]; ?>
                            </span>
                        </td>
                        <td style="padding: 10px; border-bottom: 1px solid #dee2e6;">
                            <?php echo $history['notes'] ? htmlspecialchars($history['notes']) : '—'; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <div style="margin-top: 30px; display: flex; gap: 15px; justify-content: flex-end;">
        <button onclick="window.print()" style="background: #6c757d; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer;">
            📄 Друкувати
        </button>
        <button onclick="closeModal('viewModal')" style="background: #42947b; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer;">
            Закрити
        </button>
    </div>
</div>