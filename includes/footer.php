<?php
/**
 * Shared HTML Footer
 */

declare(strict_types=1);
?>
</main>
<footer class="footer">
    <div class="container footer-inner">
        <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. Built with PHP 8+, MySQL &amp; Vanilla JS.</span>
    </div>
</footer>
<?php if (!empty($pageScripts) && is_array($pageScripts)): ?>
    <?php foreach ($pageScripts as $scriptPath): ?>
        <script src="<?= e(url($scriptPath)) ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
