<?php
// /admin/ajax/get-payment.php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/admin-functions.php';

// Тільки для адміністраторів
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    die('Доступ заборонено');
}

$paymentId = intval($_GET['id'] ?? 0);
if (!$paymentId) {
    die('Не вказано ID платежу');
}

$payment = $db->getRow("
    SELECT p.*, 
           u.email, 
           u.phone,
           u.full_name, 
           u.studio_name,
           u.city,
           u.country,
           u.role,
           c.certificate_number,
           c.status as cert_status,
           c.issued_at as cert_issued,
           a.status as app_status
    FROM payments p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN certificates c ON p.user_id = c.user_id
    LEFT JOIN applications a ON p.user_id = a.user_id
    WHERE p.id = ?
", [$paymentId]);

if (!$payment) {
    echo '<p style="color: #dc3545;">Платіж не знайдено</p>';
    exit;
}

// Отримуємо історію платежу
$history = $db->getRows("
    SELECT * FROM payment_history 
    WHERE payment_id = ? 
    ORDER BY created_at DESC
", [$paymentId]);

// Форматуємо дані
function formatDate($date) {
    if (!$date || $date == '0000-00-00 00:00:00') return '—';
    return date('d.m.Y H:i', strtotime($date));
}

$methodLabels = [
    'bank' => '🏦 Банківський переказ',
    'crypto' => '🔗 Криптовалюта',
    'card' => '💳 Картка'
];

$statusLabels = [
    'completed' => ['✅ Оплачено', '#28a745'],
    'pending' => ['⏳ Очікує підтвердження', '#ffc107'],
    'failed' => ['❌ Не вдалося', '#dc3545'],
    'cancelled' => ['🚫 Скасовано', '#6c757d']
];

$statusInfo = $statusLabels[$payment['status']] ?? ['Невідомо', '#6c757d'];
?>
<div style="font-family: Arial, sans-serif; line-height: 1.6;">
    <!-- Основна інформація -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 30px;">
        <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
            <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Інформація про платіж</h4>
            
            <p><strong>ID платежу:</strong> #<?php echo str_pad($payment['id'], 5, '0', STR_PAD_LEFT); ?></p>
            <p><strong>Сума:</strong> 
                <span style="font-size: 1.5em; font-weight: bold; color: #42947b;">
                    <?php echo number_format($payment['amount'], 0); ?> грн
                </span>
            </p>
            <p><strong>Статус:</strong> 
                <span style="background: <?php echo $statusInfo[1]; ?>; color: white; padding: 5px 15px; border-radius: 20px; font-weight: 500;">
                    <?php echo $statusInfo[0]; ?>
                </span>
            </p>
            <p><strong>Метод оплати:</strong> 
                <?php echo $methodLabels[$payment['method']] ?? $payment['method']; ?>
            </p>
            <p><strong>Дата створення:</strong> <?php echo formatDate($payment['created_at']); ?></p>
            <p><strong>Дата оновлення:</strong> <?php echo formatDate($payment['updated_at']); ?></p>
            
            <?php if ($payment['transaction_id']): ?>
                <p><strong>ID транзакції:</strong> 
                    <code style="background: #e9ecef; padding: 3px 8px; border-radius: 3px; font-family: monospace;">
                        <?php echo htmlspecialchars($payment['transaction_id']); ?>
                    </code>
                </p>
            <?php endif; ?>
            
            <?php if ($payment['description']): ?>
                <p><strong>Опис:</strong> <?php echo htmlspecialchars($payment['description']); ?></p>
            <?php endif; ?>
        </div>
        
        <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
            <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Дані користувача</h4>
            
            <p><strong>Email:</strong> <?php echo htmlspecialchars($payment['email']); ?></p>
            <?php if ($payment['phone']): ?>
                <p><strong>Телефон:</strong> <?php echo htmlspecialchars($payment['phone']); ?></p>
            <?php endif; ?>
            
            <p><strong>ПІБ / Назва:</strong> 
                <?php 
                $name = $payment['full_name'] ?: $payment['studio_name'];
                echo $name ? htmlspecialchars($name) : '—';
                ?>
            </p>
            
            <p><strong>Місто/Країна:</strong> 
                <?php echo htmlspecialchars($payment['city'] ? $payment['city'] . ', ' . $payment['country'] : '—'); ?>
            </p>
            
            <p><strong>Роль:</strong> 
                <?php 
                $roleLabels = [
                    'admin' => 'Адміністратор',
                    'master' => 'Тату-майстер',
                    'studio' => 'Тату-студія'
                ];
                echo $roleLabels[$payment['role']] ?? $payment['role'];
                ?>
            </p>
            
            <?php if ($payment['certificate_number']): ?>
                <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #dee2e6;">
                    <p><strong>Сертифікат:</strong> 
                        <span style="color: #28a745; font-weight: 500;">✅ <?php echo htmlspecialchars($payment['certificate_number']); ?></span>
                    </p>
                    <p><strong>Статус сертифіката:</strong> 
                        <?php 
                        $certStatusColors = [
                            'valid' => '#28a745',
                            'suspended' => '#ffc107',
                            'revoked' => '#dc3545'
                        ];
                        $certColor = $certStatusColors[$payment['cert_status']] ?? '#6c757d';
                        ?>
                        <span style="color: <?php echo $certColor; ?>;">
                            <?php 
                            $certLabels = [
                                'valid' => 'Дійсний',
                                'suspended' => 'Призупинений',
                                'revoked' => 'Анульований'
                            ];
                            echo $certLabels[$payment['cert_status']] ?? $payment['cert_status'];
                            ?>
                        </span>
                    </p>
                    <?php if ($payment['cert_issued']): ?>
                        <p><strong>Видано:</strong> <?php echo formatDate($payment['cert_issued']); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Банківські реквізити для оплати -->
    <?php if ($payment['method'] === 'bank' && $payment['status'] === 'pending'): ?>
    <div style="background: #fff3cd; padding: 20px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #ffeaa7;">
        <h4 style="margin-top: 0; color: #856404;">💳 Банківські реквізити для оплати</h4>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px;">
            <div>
                <p><strong>Отримувач:</strong><br>
                ТОВ "DERMASAFE CERTIFICATION"<br>
                ЄДРПОУ: 12345678</p>
            </div>
            <div>
                <p><strong>Банк:</strong><br>
                АТ "УКРСИББАНК"<br>
                МФО: 351005</p>
            </div>
            <div>
                <p><strong>Рахунок:</strong><br>
                UA123456789012345678901234567</p>
            </div>
            <div>
                <p><strong>Призначення платежу:</strong><br>
                <code style="background: white; padding: 5px 10px; border-radius: 3px; font-family: monospace;">
                    Оплата сертифікації #<?php echo str_pad($payment['id'], 5, '0', STR_PAD_LEFT); ?>
                </code>
            </div>
        </div>
        <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ffeaa7;">
            <p><strong>💡 Інструкція:</strong> Після оплати завантажте квитанцію у формі нижче або надішліть на payments@dermasafe.com.ua</p>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Крипто реквізити -->
    <?php if ($payment['method'] === 'crypto' && $payment['status'] === 'pending'): ?>
    <div style="background: #d1ecf1; padding: 20px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #bee5eb;">
        <h4 style="margin-top: 0; color: #0c5460;">🔗 Криптовалютні реквізити</h4>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px;">
            <div>
                <p><strong>USDT (TRC20):</strong><br>
                <code style="background: white; padding: 5px 10px; border-radius: 3px; font-family: monospace; word-break: break-all;">
                    TYtq4vGqQ2v8N5v7N8v9N0v1N2v3N4v5N6
                </code></p>
            </div>
            <div>
                <p><strong>Bitcoin (BTC):</strong><br>
                <code style="background: white; padding: 5px 10px; border-radius: 3px; font-family: monospace; word-break: break-all;">
                    1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa
                </code></p>
            </div>
            <div>
                <p><strong>Ethereum (ETH):</strong><br>
                <code style="background: white; padding: 5px 10px; border-radius: 3px; font-family: monospace; word-break: break-all;">
                    0x742d35Cc6634C0532925a3b844Bc9eE0a43C3d7b
                </code></p>
            </div>
        </div>
        <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #bee5eb;">
            <p><strong>💡 Інструкція:</strong> Надішліть точну суму <?php echo number_format($payment['amount'], 0); ?> UAH еквівалент. Після відправки надайте хеш транзакції.</p>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Історія платежу -->
    <?php if (!empty($history)): ?>
    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
        <h4 style="margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px;">Історія платежу</h4>
        
        <div style="max-height: 200px; overflow-y: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #e9ecef;">
                        <th style="padding: 10px; text-align: left; border-bottom: 2px solid #dee2e6;">Дата</th>
                        <th style="padding: 10px; text-align: left; border-bottom: 2px solid #dee2e6;">Статус</th>
                        <th style="padding: 10px; text-align: left; border-bottom: 2px solid #dee2e6;">Деталі</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $item): ?>
                    <tr>
                        <td style="padding: 10px; border-bottom: 1px solid #dee2e6; font-size: 0.9em;">
                            <?php echo formatDate($item['created_at']); ?>
                        </td>
                        <td style="padding: 10px; border-bottom: 1px solid #dee2e6;">
                            <?php 
                            $itemStatusInfo = $statusLabels[$item['status']] ?? ['Невідомо', '#6c757d'];
                            ?>
                            <span style="background: <?php echo $itemStatusInfo[1]; ?>; color: white; padding: 3px 10px; border-radius: 15px; font-size: 0.85em;">
                                <?php echo $itemStatusInfo[0]; ?>
                            </span>
                        </td>
                        <td style="padding: 10px; border-bottom: 1px solid #dee2e6; font-size: 0.9em;">
                            <?php echo $item['notes'] ? htmlspecialchars($item['notes']) : '—'; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Форма завантаження квитанції -->
    <?php if ($payment['status'] === 'pending' && $payment['method'] === 'bank'): ?>
    <div style="background: #e8f4f8; padding: 20px; border-radius: 8px; margin-top: 20px;">
        <h4 style="margin-top: 0; color: #2c3e50;">📤 Завантажити квитанцію про оплату</h4>
        <form id="uploadReceiptForm" method="POST" action="/dermasafe.com.ua/admin/ajax/upload-receipt.php" enctype="multipart/form-data" style="margin-top: 15px;">
            <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
            
            <div style="display: flex; gap: 15px; align-items: flex-end;">
                <div style="flex: 1;">
                    <label style="display: block; margin-bottom: 8px; font-weight: 500;">Виберіть файл (JPG, PNG, PDF до 5MB):</label>
                    <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.pdf" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px;">
                </div>
                <div>
                    <button type="submit" style="background: #42947b; color: white; border: none; padding: 10px 25px; border-radius: 5px; cursor: pointer;">
                        📤 Завантажити
                    </button>
                </div>
            </div>
            
            <?php if ($payment['receipt_file']): ?>
            <div style="margin-top: 15px; padding: 10px; background: white; border-radius: 5px;">
                <strong>Завантажена квитанція:</strong>
                <a href="/dermasafe.com.ua/uploads/receipts/<?php echo htmlspecialchars($payment['receipt_file']); ?>" target="_blank" style="color: #42947b; text-decoration: none; margin-left: 10px;">
                    📄 Переглянути
                </a>
            </div>
            <?php endif; ?>
        </form>
    </div>
    <?php endif; ?>
    
    <!-- Кнопки дій -->
    <div style="margin-top: 30px; display: flex; gap: 15px; flex-wrap: wrap;">
        <button onclick="window.print()" 
                style="background: #6c757d; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
            📄 Друкувати
        </button>
        
        <?php if ($payment['status'] === 'pending'): ?>
            <button onclick="confirmPayment(<?php echo $payment['id']; ?>)" 
                    style="background: #28a745; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
                ✅ Підтвердити оплату
            </button>
            <button onclick="cancelPayment(<?php echo $payment['id']; ?>)" 
                    style="background: #dc3545; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500;">
                🚫 Скасувати оплату
            </button>
        <?php elseif ($payment['status'] === 'completed' && $payment['certificate_number']): ?>
            <a href="/dermasafe.com.ua/verify.php?code=<?php echo urlencode($payment['certificate_number']); ?>" 
               target="_blank" 
               style="background: #42947b; color: white; text-decoration: none; padding: 12px 25px; border-radius: 5px; font-weight: 500;">
                📜 Перевірити сертифікат
            </a>
        <?php endif; ?>
        
        <button onclick="closeModal('viewModal')" 
                style="background: #42947b; color: white; border: none; padding: 12px 25px; border-radius: 5px; cursor: pointer; font-weight: 500; margin-left: auto;">
            Закрити
        </button>
    </div>
</div>

<script>
// Обробка форми завантаження квитанції
document.getElementById('uploadReceiptForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    
    fetch(this.action, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Квитанцію завантажено успішно!');
            location.reload();
        } else {
            alert('Помилка: ' + data.message);
        }
    })
    .catch(error => {
        alert('Помилка сервера при завантаженні файлу');
    });
});
</script>