<?php
$isDashboard = $isDashboard ?? false;
?>
<?php if ($isDashboard): ?>
        </main><!-- /.dashboard-content -->
    </div><!-- /.dashboard-main -->
</div><!-- /.dashboard-wrapper -->
<?php else: ?>
</main>

<!-- ════ FOOTER ════ -->
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-brand">
                <a href="<?= APP_URL ?>" class="brand-logo">
                    <span class="brand-icon">🎭</span>
                    <strong><?= APP_NAME ?></strong>
                </a>
                <p>Your premier platform connecting clients with the finest entertainment talent in East Africa.</p>
                <div class="social-links">
                    <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="#" aria-label="Twitter/X"><i class="fa-brands fa-x-twitter"></i></a>
                    <a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
                    <a href="#" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
                </div>
            </div>

            <div>
                <h4>Explore</h4>
                <ul>
                    <li><a href="<?= APP_URL ?>/client/search.php?category=mc">Masters of Ceremony</a></li>
                    <li><a href="<?= APP_URL ?>/client/search.php?category=dj">DJs</a></li>
                    <li><a href="<?= APP_URL ?>/client/search.php?category=performance_group">Performance Groups</a></li>
                    <li><a href="<?= APP_URL ?>/index.php#how-it-works">How It Works</a></li>
                </ul>
            </div>

            <div>
                <h4>For Providers</h4>
                <ul>
                    <li><a href="<?= APP_URL ?>/auth/register.php?type=provider">Join as Provider</a></li>
                    <li><a href="<?= APP_URL ?>/provider/dashboard.php">Provider Dashboard</a></li>
                    <li><a href="#">Success Stories</a></li>
                    <li><a href="#">Provider FAQ</a></li>
                </ul>
            </div>

            <div>
                <h4>Support</h4>
                <ul>
                    <li><a href="#">Help Center</a></li>
                    <li><a href="#">Contact Us</a></li>
                    <li><a href="#">Privacy Policy</a></li>
                    <li><a href="#">Terms of Service</a></li>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <p>© <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved.</p>
            <p>Made with ❤️ for East Africa's entertainment industry.</p>
        </div>
    </div>
</footer>
<?php endif; ?>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?= $extraScript ?? '' ?>
</body>
</html>
