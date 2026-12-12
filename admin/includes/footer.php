<?php
$pageScripts = $pageScripts ?? [];
?>
</main>
<footer class="admin-footer">
    <div class="container">
        <p>&copy; <?= date('Y') ?> Rokunin Apparel — Admin area</p>
    </div>
</footer>
<script src="<?= url('assets/js/main.js') ?>"></script>
<?php foreach ($pageScripts as $js): ?>
    <script src="<?= url($js) ?>"></script>
<?php endforeach; ?>
</body>
</html>