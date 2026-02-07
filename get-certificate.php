<?php
// /admin/ajax/get-certificate.php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/admin-functions.php';

// Тільки для адміністраторів
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    die('Доступ заборонено');
}

$certId = intval($_GET['id'] ?? 0);
if (!$certId) {
    die('Не вказано ID сертифіката');
}

$certificate = $db->getRow("
    SELECT c.*, 
           u.email, 
           u.phone,
           u.full_name, 
           u.studio_name,
           u.city,
           u.country,
           u.role,
           e.score as exam_score,
           e.passed as exam_passed,
           e.started_at as exam_started,
           e.finished_at as exam_finished,
           p.amount as payment_amount,
           p.status as payment_status,
           p.created_at as payment_date
    FROM certificates c
    LEFT JOIN users u ON c.user_id = u.id
    LEFT JOIN exam_attempts e ON c.user_id = e.user_id AND e.passed = 1
    LEFT JOIN payments p ON c.user_id = p.user_id AND p.status = 'completed'
    WHERE c.id = ?
", [$certId]);

if (!$certificate) {
    echo '<p style="color: #dc3545;">Сертифікат не знайдено</p>';
    exit;
}

// Отримуємо історію змін статусів
$statusHistory = $db->getRows("
    SELECT ch.*, u.email as admin_email 
    FROM certificate_history ch
    LEFT JOIN users u ON ch.admin_id = u.id
    WHERE ch.certificate_id = ? 
    ORDER BY ch.created_at DESC
", [$certId]);

// Форматуємо дані для відображення
function formatDate($date) {
    if (!$date || $date == '0000-00-00 00:00:00') return '—';
    return date('d.m.Y H:i', strtotime($date));
}

$typeLabel = $certificate['type'] === 'master' ? 'Тату-майстер' : 'Тату-студія';

$statusLabels = [
    'valid' => ['Дійсний', '#28a745'],
    'suspended' => ['Призупинений', '#ffc107'],
    'revoked' => ['Анульований', '#dc3545']
];
$statusInfo = $statusLabels[$certificate['status']] ?? ['Невідомо', '#6c757d'];

$actionLabels = [
    'suspend' => 'Призупинено',
    'revoke' => 'Анульовано',
    'activate' => 'Активовано'
];
?>
<div style="font-family: Arial, sans-serif; line-height: 1.6;">
    <!-- QR код та основна інформація -->
    <div style="display: flex; gap: 30px; margin-bottom: 30px; flex-wrap: wrap;">
        <div style="flex: 1; min-width: 300px;">
            <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
                <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Основна інформація</h4>
                
                <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 20px;">
                    <div style="font-size: 2em; background: white; padding: 15px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1);">
                        📜
                    </div>
                    <div>
                        <h3 style="margin: 0; color: #2c3e50;"><?php echo htmlspecialchars($certificate['certificate_number']); ?></h3>
                        <div style="color: #666; font-size: 0.9em;">ID: <?php echo $certificate['id']; ?></div>
                    </div>
                </div>
                
                <p><strong>Тип сертифікації:</strong> <?php echo $typeLabel; ?></p>
                <p><strong>Статус:</strong> 
                    <span style="background: <?php echo $statusInfo[1]; ?>; color: white; padding: 5px 15px; border-radius: 20px; font-weight: 500;">
                        <?php echo $statusInfo[0]; ?>
                    </span>
                </p>
                <p><strong>Дата видачі:</strong> <?php echo formatDate($certificate['issued_at']); ?></p>
                <p><strong>Дата оновлення:</strong> <?php echo formatDate($certificate['updated_at']); ?></p>
                
                <?php if ($certificate['expires_at'] && $certificate['expires_at'] != '0000-00-00 00:00:00'): ?>
                    <?php 
                    $expiresDate = new DateTime($certificate['expires_at']);
                    $now = new DateTime();
                    $daysLeft = $now->diff($expiresDate)->days;
                    $color = $daysLeft < 30 ? '#dc3545' : ($daysLeft < 90 ? '#ffc107' : '#28a745');
                    ?>
                    <p><strong>Дійсний до:</strong> 
                        <span style="color: <?php echo $color; ?>; font-weight: 500;">
                            <?php echo formatDate($certificate['expires_at']); ?>
                            (<?php echo $daysLeft; ?> днів)
                        </span>
                    </p>
                <?php endif; ?>
            </div>
        </div>
        
        <div style="flex: 1; min-width: 300px;">
            <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
                <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Дані власника</h4>
                
                <p><strong>Email:</strong> <?php echo htmlspecialchars($certificate['email']); ?></p>
                <?php if ($certificate['phone']): ?>
                    <p><strong>Телефон:</strong> <?php echo htmlspecialchars($certificate['phone']); ?></p>
                <?php endif; ?>
                
                <p><strong>ПІБ / Назва:</strong> 
                    <?php 
                    $name = $certificate['full_name'] ?: $certificate['studio_name'];
                    echo $name ? htmlspecialchars($name) : '—';
                    ?>
                </p>
                
                <p><strong>Місто/Країна:</strong> 
                    <?php echo htmlspecialchars($certificate['city'] ? $certificate['city'] . ', ' . $certificate['country'] : '—'); ?>
                </p>
                
                <p><strong>Роль у системі:</strong> 
                    <?php 
                    $roleLabels = [
                        'admin' => 'Адміністратор',
                        'master' => 'Тату-майстер',
                        'studio' => 'Тату-студія'
                    ];
                    echo $roleLabels[$certificate['role']] ?? $certificate['role'];
                    ?>
                </p>
                
                <?php if ($certificate['exam_passed']): ?>
                    <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #dee2e6;">
                        <p><strong>Результат іспиту:</strong> 
                            <span style="color: #28a745; font-weight: 500;">✅ <?php echo $certificate['exam_score']; ?>/40 балів</span>
                        </p>
                        <p><strong>Дата іспиту:</strong> <?php echo formatDate($certificate['exam_finished']); ?></p>
                    </div>
                <?php endif; ?>
                
                <?php if ($certificate['payment_status'] === 'completed'): ?>
                    <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #dee2e6;">
                        <p><strong>Оплата:</strong> 
                            <span style="color: #28a745;">✅ <?php echo number_format($certificate['payment_amount'], 0); ?> грн</span>
                        </p>
                        <p><strong>Дата оплати:</strong> <?php echo formatDate($certificate['payment_date']); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- QR код для перевірки -->
    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 30px; text-align: center;">
        <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">QR-код для перевірки</h4>
        
        <?php
        // Генеруємо QR код
        $verifyUrl = "https://dermasafe.com.ua/verify.php?code=" . urlencode($certificate['certificate_number']);
        ?>
        
        <div style="display: inline-block; background: white; padding: 20px; border-radius: 10px; box-shadow: 0 3px 10px rgba(0,0,0,0.1);">
            <div style="margin-bottom: 15px; color: #42947b; font-weight: bold; font-size: 1.2em;">
                <?php echo htmlspecialchars($certificate['certificate_number']); ?>
            </div>
            
            <!-- Тут буде QR код (потрібно підключити бібліотеку) -->
            <div style="width: 200px; height: 200px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px; border-radius: 5px;">
                <div style="text-align: center; color: #666;">
                    <div style="font-size: 3em;">📱</div>
                    <div>QR код</div>
                </div>
            </div>
            
            <div style="font-size: 0.9em; color: #666; margin-bottom: 15px;">
                Скануйте для перевірки дійсності
            </div>
            
            <a href="<?php echo $verifyUrl; ?>" target="_blank" 
               style="display: inline-block; background: #42947b; color: white; text-decoration: none; padding: 10px 20px; border-radius: 5px; font-weight: 500;">
                🔗 Відкрити сторінку перевірки
            </a>
        </div>
        
        <div style="margin-top: 20px; font-size: 0.9em; color: #666;">
            <div>Посилання для перевірки:</div>
            <input type="text" value="<?php echo $verifyUrl; ?>" 
                   style="width: 100%; max-width: 500px; padding: 8px; border: 1px solid #ddd; border-radius: 5px; margin-top: 5px; font-family: monospace; font-size: 0.9em;"
                   onclick="this.select()" readonly>
        </div>
    </div>
    
    <!-- Історія змін -->
    <?php if (!empty($statusHistory)): ?>
    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
        <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Історія змін статусу</h4>
        
        <div style="max-height: 300px; overflow-y: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #e9ecef;">
                        <th style="padding: 12px; text-align: left; border-bottom: 2px solid #dee2e6;">Дата</th>
                        <th style="padding: 12px; text-align: left; border-bottom: 2px solid #dee2e6;">Дія</th>
                        <th style="padding: 12px; text-align: left; border-bottom: 2px solid #dee2e6;">Адміністратор</th>
                        <th style="padding: 12px; text-align: left; border-bottom: 2px solid #dee2e6;">Причина</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($statusHistory as $history): ?>
                    <tr>
                        <td style="padding: 12px; border-bottom: 1px solid #dee2e6; font-size: 0.9em;">
                            <?php echo formatDate($history['created_at']); ?>
                        </td>
                        <td style="padding: 12px; border-bottom: 1px solid #dee2e6;">
                            <?php 
                            $actionColor = $history['action'] === 'revoke' ? '#dc3545' : 
                                         ($history['action'] === 'suspend' ? '#ffc107' : '#28a745');
                            ?>
                            <span style="background: <?php echo $actionColor; ?>; color: white; padding: 4px 10px; border-radius: 15px; font-size: 0.85em;">
                                <?php echo $actionLabels[$history['action']] ?? $history['action']; ?>
                            </span>
                        </td>
                        <td style="padding: 12px; border-bottom: 1px solid #dee2e6; font-size: 0.9em;">
                            <?php echo $history['admin_email'] ? htmlspecialchars($history['admin_email']) : '—'; ?>
                        </td>
                        <td style="padding: 12px; border-bottom: 1px solid #dee2e6; font-size: 0.9em;">
                            <?php echo $history['reason'] ? htmlspecialchars($history['reason']) : '—'; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Кнопки дій -->
    <div style="margin-top: 30px; display: flex; gap: 15px; flex-wrap: wrap;">
        <button onclick="window.print()" 
                style="background: #6c757d; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
            📄 Друкувати інформацію
        </button>
        
        <?php if ($certificate['status'] === 'valid'): ?>
            <button onclick="showSuspendModal(<?php echo $certificate['id']; ?>, '<?php echo htmlspecialchars($certificate['certificate_number']); ?>')" 
                    style="background: #ffc107; color: #212529; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
                ⏸️ Призупинити сертифікат
            </button>
            <button onclick="showRevokeModal(<?php echo $certificate['id']; ?>, '<?php echo htmlspecialchars($certificate['certificate_number']); ?>')" 
                    style="background: #dc3545; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
                🗑️ Анулювати сертифікат
            </button>
        <?php elseif ($certificate['status'] === 'suspended'): ?>
            <button onclick="showActivateModal(<?php echo $certificate['id']; ?>, '<?php echo htmlspecialchars($certificate['certificate_number']); ?>')" 
                    style="background: #28a745; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
                ▶️ Активувати сертифікат
            </button>
            <button onclick="showRevokeModal(<?php echo $certificate['id']; ?>, '<?php echo htmlspecialchars($certificate['certificate_number']); ?>')" 
                    style="background: #dc3545; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
                🗑️ Анулювати сертифікат
            </button>
        <?php elseif ($certificate['status'] === 'revoked'): ?>
            <button onclick="showActivateModal(<?php echo $certificate['id']; ?>, '<?php echo htmlspecialchars($certificate['certificate_number']); ?>')" 
                    style="background: #28a745; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
                ▶️ Активувати сертифікат
            </button>
        <?php endif; ?>
        
        <button onclick="closeModal('viewModal')" 
                style="background: #42947b; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500; margin-left: auto;">
            Закрити
        </button>
    </div>
</div>