<?php
require_once __DIR__ . '/includes/init.php';

$user = require_customer($pdo);
$errors = [];

if (is_post()) {
    verify_csrf();
    $amount = (float) ($_POST['amount'] ?? 0);
    if ($amount < 100 || $amount > 50000) {
        $errors[] = 'Add an amount between Rs. 100 and Rs. 50,000.';
    } else {
        record_wallet_transaction($pdo, $user['id'], null, 'credit', $amount, 'Simulated wallet top-up');
        set_flash('success', 'Wallet balance added successfully.');
        redirect('wallet.php');
    }
}

$balance = wallet_balance($pdo, $user['id']);
$stmt = $pdo->prepare('SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$user['id']]);
$transactions = $stmt->fetchAll();

$page_title = 'Wallet';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">Wallet</span>
                <h1>Muncho wallet</h1>
                <p>Add simulated balance, pay at checkout, and review wallet transaction history.</p>
            </div>
            <a class="btn btn-ghost" href="<?= url('dashboard.php') ?>">Back to dashboard</a>
        </div>

        <?php if ($errors): ?>
            <div class="alert badge-danger" style="margin-bottom: 18px;"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>

        <div class="grid grid-2">
            <form class="card card-body form-grid" method="post">
                <?= csrf_field() ?>
                <h2>Wallet balance</h2>
                <div class="stat-card wallet-balance-card">
                    <strong><?= format_money($balance) ?></strong>
                    <span>Available balance</span>
                </div>
                <div class="field">
                    <label>Add balance</label>
                    <input type="number" name="amount" min="100" max="50000" step="50" placeholder="1000" required>
                </div>
                <button class="btn btn-primary" type="submit">Add simulated balance</button>
            </form>

            <div class="card card-body wallet-history-card">
                <h2>Transaction history</h2>
                <div class="table-wrap wallet-table-wrap">
                    <table class="wallet-table">
                        <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Balance</th></tr></thead>
                        <tbody>
                        <?php foreach ($transactions as $transaction): ?>
                            <tr>
                                <td><?= e(date('d M Y, h:i A', strtotime($transaction['created_at']))) ?><br><span class="help-text"><?= e($transaction['transaction_id']) ?></span></td>
                                <td><?= e($transaction['type']) ?><br><span class="help-text"><?= e($transaction['description']) ?></span></td>
                                <td><?= format_money($transaction['amount']) ?></td>
                                <td><?= format_money($transaction['balance_after']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$transactions): ?>
                            <tr><td colspan="4">No wallet transactions yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
