<?php
/*
 * Shared footer for customer-facing pages.
 * Before including this file, a page can set:
 *   $pageScripts = ['assets/js/cart.js'];        (extra JS files for that page)
 */
$pageScripts = $pageScripts ?? [];
?>
</main>

<footer class="site-footer">
    <div class="container footer-grid">
        <div>
            <p class="footer-brand">ROKUNIN APPAREL</p>
            <p>Wear the Spirit of Japan.</p>
        </div>
        <div>
            <p class="footer-heading">Contact</p>
            <p><a href="mailto:hello@rokunin.example">hello@rokunin.example</a></p>
            <p><a href="#" target="_blank" rel="noopener">Instagram</a> · <a href="#" target="_blank" rel="noopener">TikTok</a></p>
        </div>
        <div>
            <p class="footer-heading">Info</p>
            <p><a href="<?= url('pages/delivery.php') ?>">Delivery</a></p>
            <p><a href="<?= url('pages/payment-info.php') ?>">Payment</a></p>
            <p><a href="<?= url('pages/privacy.php') ?>">Privacy Notice</a></p>
        </div>
    </div>
    <p class="footer-copy">&copy; <?= date('Y') ?> Rokunin Apparel</p>
</footer>

<script src="<?= url('assets/js/main.js') ?>"></script>
<?php foreach ($pageScripts as $js): ?>
    <script src="<?= url($js) ?>"></script>
<?php endforeach; ?>
</body>
</html>