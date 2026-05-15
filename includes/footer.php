<?php
$footerScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$themeScriptVersion = @filemtime(__DIR__ . '/../assets/js/theme.js') ?: time();
$appScriptVersion = @filemtime(__DIR__ . '/../assets/js/app.js') ?: time();
if (str_contains($footerScript, '/admin/') || str_contains($footerScript, '/seller/') || str_contains($footerScript, '/delivery/')): ?>
</main>

<script src="<?= url('assets/js/theme.js?v=' . $themeScriptVersion) ?>"></script>
<script src="<?= url('assets/js/app.js?v=' . $appScriptVersion) ?>"></script>
</body>
</html>
<?php return; ?>
<?php endif; ?>

</main>

<footer class="site-footer">
    <div class="container footer-newsletter">
        <div>
            <span class="eyebrow">Fresh deals</span>
            <h2>Get the best bites in your inbox</h2>
            <p>Weekly restaurant picks, limited offers, and new menu drops from Muncho.</p>
        </div>
        <form class="newsletter-control" aria-label="Newsletter signup" method="post" action="<?= url('contact.php#newsletter') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="newsletter">
            <input type="email" name="email" placeholder="Email address" aria-label="Email address" required>
            <button class="btn btn-primary" type="submit">Notify me</button>
        </form>
    </div>

    <div class="container footer-grid">
        <div class="footer-about">
            <a class="brand footer-brand" href="<?= url('index.php') ?>">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" role="img">
                        <path d="M7 3h10a4 4 0 0 1 4 4v1H3V7a4 4 0 0 1 4-4Z"></path>
                        <path d="M4 10h16l-1.2 8.2A3 3 0 0 1 15.8 21H8.2a3 3 0 0 1-3-2.8L4 10Z"></path>
                        <path d="M9 14h6"></path>
                    </svg>
                </span>
                <span>Muncho</span>
            </a>
            <p>Premium food ordering for nearby restaurants, quick checkout, and reliable delivery updates.</p>
        </div>
        <div>
            <h4>Quick Links</h4>
            <a href="<?= url('index.php') ?>">Home</a>
            <a href="<?= url('restaurants.php') ?>">Restaurants</a>
            <a href="<?= url('restaurants.php') ?>">Menu</a>
            <a href="<?= url('index.php#offers') ?>">Offers</a>
            <a href="<?= url('about.php') ?>">About</a>
            <a href="<?= url('cart.php') ?>">Cart</a>
        </div>
        <div>
            <h4>Support</h4>
            <a href="<?= url('contact.php#help') ?>">Help Center</a>
            <a href="<?= url('contact.php#faq') ?>">FAQs</a>
            <a href="<?= url('contact.php#contact-form') ?>">Contact Us</a>
            <a href="<?= url('contact.php#privacy') ?>">Privacy Policy</a>
            <a href="<?= url('contact.php#terms') ?>">Terms & Conditions</a>
        </div>
        <div>
            <h4>Contact</h4>
            <p>Phone: 042-0000000</p>
            <p>Email: support@muncho.test</p>
            <div class="social-links" aria-label="Social media links">
                <a href="https://www.facebook.com/" target="_blank" rel="noreferrer" aria-label="Facebook">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 8h3V4h-3c-3 0-5 2-5 5v3H6v4h3v4h4v-4h3l1-4h-4V9c0-.6.4-1 1-1Z"></path></svg>
                </a>
                <a href="https://www.instagram.com/" target="_blank" rel="noreferrer" aria-label="Instagram">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="5"></rect><circle cx="12" cy="12" r="3.5"></circle><path d="M17.5 6.8v.1"></path></svg>
                </a>
                <a href="https://x.com/" target="_blank" rel="noreferrer" aria-label="Twitter">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 5 14 14M19 5 5 19"></path></svg>
                </a>
            </div>
        </div>
    </div>
    <div class="footer-bottom">
        <span>&copy; 2026 Muncho. All Rights Reserved.</span>
        <span>Fast food ordering, built beautifully.</span>
    </div>
</footer>

<script src="<?= url('assets/js/theme.js?v=' . $themeScriptVersion) ?>"></script>
<script src="<?= url('assets/js/app.js?v=' . $appScriptVersion) ?>"></script>
</body>
</html>
