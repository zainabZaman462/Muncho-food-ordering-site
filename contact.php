<?php
require_once __DIR__ . '/includes/init.php';

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? 'support';
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($action === 'newsletter') {
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            simulated_email_log($pdo, $email, 'visitor', null, 'Muncho newsletter signup', 'Visitor subscribed to Muncho updates.', 'queued', 'Newsletter signup captured locally.');
            set_flash('success', 'You are on the Muncho updates list.');
            redirect('contact.php#newsletter');
        }

        set_flash('error', 'Please enter a valid email address for updates.');
        redirect('contact.php#newsletter');
    }

    if ($name && filter_var($email, FILTER_VALIDATE_EMAIL) && $message) {
        set_flash('success', 'Support message received. Our team will review it shortly.');
        redirect('contact.php#contact-form');
    }

    set_flash('error', 'Please complete all support fields with a valid email.');
    redirect('contact.php#contact-form');
}

$page_title = 'Contact Support';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-hero">
    <div class="container">
        <span class="eyebrow">Support</span>
        <h1>Contact Muncho</h1>
        <p>Get help with orders, payments, rider tracking, restaurant onboarding, and account questions.</p>
    </div>
</section>

<section class="section" id="help">
    <div class="container grid grid-2">
        <form class="card card-body form-grid" method="post" id="contact-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="support">
            <h2>Send a message</h2>
            <div class="field">
                <label>Name</label>
                <input name="name" required>
            </div>
            <div class="field">
                <label>Email</label>
                <input type="email" name="email" required>
            </div>
            <div class="field">
                <label>Message</label>
                <textarea name="message" required></textarea>
            </div>
            <button class="btn btn-primary" type="submit">Submit support request</button>
        </form>

        <div class="card card-body">
            <h2>Contact details</h2>
            <p><strong>Email:</strong> support@muncho.test</p>
            <p><strong>Phone:</strong> 042-0000000</p>
            <p><strong>Address:</strong> Lahore, Pakistan</p>
            <p class="help-text">Send order questions, restaurant onboarding requests, or account support messages.</p>
        </div>
    </div>
</section>

<section class="section section-tight" id="faq">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="eyebrow">FAQs</span>
                <h2>Common questions</h2>
                <p>Quick answers for customers, restaurants, and riders.</p>
            </div>
        </div>
        <div class="grid grid-3">
            <article class="card card-body">
                <h3>How do I track my order?</h3>
                <p>Open your order history and choose Track live. Muncho shows restaurant, rider, customer location pins, status, and ETA.</p>
            </article>
            <article class="card card-body">
                <h3>Which payments are supported?</h3>
                <p>Cash on Delivery, credit card, debit card, JazzCash, Easypaisa, and wallet balance are available as simulated FYP payments.</p>
            </article>
            <article class="card card-body">
                <h3>Can I request a refund?</h3>
                <p>Yes. Open a delivered order, choose Request refund, select the reason, and admin will approve, reject, or complete it.</p>
            </article>
            <article class="card card-body">
                <h3>How do restaurants join?</h3>
                <p>Restaurant owners register from the seller portal. Admin approval is required before menu and order management are enabled.</p>
            </article>
            <article class="card card-body">
                <h3>How do riders receive orders?</h3>
                <p>Admin assigns a rider after the restaurant accepts the order. Online riders in the same city are shown first.</p>
            </article>
            <article class="card card-body">
                <h3>Where is my invoice?</h3>
                <p>Open Order history and select Download invoice to print or save the browser invoice as a PDF.</p>
            </article>
        </div>
    </div>
</section>

<section class="section section-tight" id="privacy">
    <div class="container grid grid-2">
        <article class="card card-body">
            <span class="eyebrow">Privacy</span>
            <h2>Privacy policy</h2>
            <p>Muncho stores account, order, address, payment simulation, chat, and notification records only for operating the food ordering experience inside this project.</p>
            <p class="help-text">Passwords are hashed, forms use CSRF protection, and database actions use prepared statements.</p>
        </article>
        <article class="card card-body" id="terms">
            <span class="eyebrow">Terms</span>
            <h2>Terms & conditions</h2>
            <p>Orders, payments, wallet top-ups, SMS, email, rider tracking, and refunds are simulated for FYP demonstration and local XAMPP use.</p>
            <p class="help-text">Real payment, SMS, email, and map API credentials should be added before production use.</p>
        </article>
    </div>
</section>

<section class="section section-tight" id="newsletter">
    <div class="container">
        <form class="card card-body newsletter-control contact-newsletter" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="newsletter">
            <input type="email" name="email" placeholder="Email address" aria-label="Email address" required>
            <button class="btn btn-primary" type="submit">Notify me</button>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
