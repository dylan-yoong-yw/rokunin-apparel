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
            <p><a href="mailto:apparelrokunin09@gmail.com">apparelrokunin09@gmail.com</a></p>
            <p><a href="<?= url('pages/contact.php') ?>">Send us an inquiry</a></p>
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