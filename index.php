<?php
$pageTitle = 'Home';
require_once __DIR__ . '/includes/functions.php';

// Redirect logged-in users to their dashboard (unless viewing home page explicitly)
if (isLoggedIn() && !isset($_GET['home'])) {
    $role = userRole();
    redirect(APP_URL . "/{$role}/dashboard.php");
}

// Fetch featured providers
$featured = db()->fetchAll(
    "SELECT pp.*, u.name, u.avatar FROM provider_profiles pp
     JOIN users u ON u.id = pp.user_id
     WHERE pp.is_approved = 1
     ORDER BY pp.is_featured DESC, pp.rating DESC
     LIMIT 8"
);

// Count by category
$catCounts = [];
foreach (array_keys(PROVIDER_CATEGORIES) as $cat) {
    $catCounts[$cat] = db()->count('provider_profiles', 'category = ? AND is_approved = 1', [$cat]);
}

$totalProviders = db()->count('provider_profiles', 'is_approved = 1');
$totalBookings  = db()->count('bookings', '1=1');
$totalClients   = db()->count('users', 'role = ?', ['client']);

require_once __DIR__ . '/includes/header.php';
?>

<!-- ══ HERO ══════════════════════════════════════════ -->
<section class="hero">
  <div class="container">
    <div class="hero-content">
      <div class="hero-eyebrow">🎉 East Africa's #1 Entertainment Marketplace</div>
      <h1>Find Perfect Entertainment For Your Event</h1>
      <p class="hero-subtitle">Connect with top-rated MCs, DJs, and performance groups. Book talent you can trust for weddings, corporate events, parties & more.</p>

      <!-- Search Bar -->
      <form class="hero-search" id="searchForm" action="<?= APP_URL ?>/client/search.php" method="GET">
        <div class="search-input-group">
          <i class="fa fa-search search-icon"></i>
          <select name="category" class="form-control">
            <option value="">All Categories</option>
            <?php foreach (PROVIDER_CATEGORIES as $key => $cat): ?>
            <option value="<?= $key ?>"><?= $cat['label'] ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="search-input-group">
          <i class="fa fa-map-marker-alt search-icon"></i>
          <input type="text" name="city" class="form-control" placeholder="City or Region">
        </div>
        <div class="search-input-group">
          <i class="fa fa-calendar search-icon"></i>
          <input type="date" name="date" class="form-control" min="<?= date('Y-m-d') ?>">
        </div>
        <button type="submit" class="btn btn-secondary btn-lg">Search</button>
      </form>

      <div class="hero-stats">
        <div class="hero-stat"><strong><?= $totalProviders ?>+</strong><span>Verified Providers</span></div>
        <div class="hero-stat"><strong><?= $totalBookings ?>+</strong><span>Events Hosted</span></div>
        <div class="hero-stat"><strong><?= $totalClients ?>+</strong><span>Happy Clients</span></div>
        <div class="hero-stat"><strong>4.9★</strong><span>Average Rating</span></div>
      </div>
    </div>
  </div>
</section>

<!-- ══ CATEGORIES ════════════════════════════════════ -->
<section class="section section-alt" id="categories">
  <div class="container">
    <div class="section-header">
      <p class="section-eyebrow">Browse by Category</p>
      <h2>What Are You Looking For?</h2>
      <p>From charismatic MCs to electrifying DJs and stunning performance groups — find the perfect entertainment for any occasion.</p>
    </div>
    <div class="category-grid">
      <?php foreach (PROVIDER_CATEGORIES as $key => $cat): ?>
      <a href="<?= APP_URL ?>/client/search.php?category=<?= $key ?>" class="category-card" style="text-decoration:none;color:inherit;">
        <div class="category-icon"><?= $cat['icon'] ?></div>
        <h3><?= $cat['label'] ?></h3>
        <p><?php
          echo match($key) {
            'mc'    => 'Charismatic hosts who keep your audience engaged and events flowing perfectly.',
            'dj'    => 'Skilled disc jockeys who set the perfect mood with the right music for every moment.',
            default => 'Dancers, bands, comedians & more to make your event truly unforgettable.',
          };
        ?></p>
        <span class="category-count"><?= $catCounts[$key] ?? 0 ?> providers available</span>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ══ FEATURED PROVIDERS ════════════════════════════ -->
<section class="section" id="featured">
  <div class="container">
    <div class="section-header">
      <p class="section-eyebrow">Top Rated Talent</p>
      <h2>Featured Providers</h2>
      <p>Discover handpicked, verified entertainment professionals loved by clients across East Africa.</p>
    </div>

    <?php if (empty($featured)): ?>
    <div class="empty-state">
      <i class="fa fa-star"></i>
      <h4>No providers yet</h4>
      <p>Be the first to join as an entertainment provider!</p>
      <a href="<?= APP_URL ?>/auth/register.php?type=provider" class="btn btn-primary mt-16">Join as Provider</a>
    </div>
    <?php else: ?>
    <div class="provider-grid">
      <?php foreach ($featured as $p): ?>
      <a href="<?= APP_URL ?>/client/provider-profile.php?id=<?= $p['id'] ?>" style="text-decoration:none;">
        <div class="provider-card">
          <div class="provider-card-cover">
            <?php if ($p['cover_image']): ?>
            <img src="<?= coverUrl($p['cover_image']) ?>" alt="cover" loading="lazy">
            <?php else: ?>
            <img src="https://images.unsplash.com/photo-1493225457124-a3eb161ffa5f?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80" alt="entertainment" loading="lazy">
            <?php endif; ?>
            <span class="provider-cat-badge"><?= categoryIcon($p['category'], $p['subcategory'] ?? null) ?> <?= categoryLabel($p['category'], $p['subcategory'] ?? null) ?></span>
            <?php if ($p['is_featured']): ?>
            <span class="featured-badge">⭐ Featured</span>
            <?php endif; ?>
          </div>
          <div class="provider-card-body">
            <img src="<?= avatarUrl($p['avatar'], $p['name']) ?>" alt="<?= clean($p['name']) ?>" class="provider-card-avatar" loading="lazy">
            <div class="provider-card-name"><?= clean($p['name']) ?></div>
            <div class="provider-card-location"><i class="fa fa-map-marker-alt"></i> <?= clean($p['city'] ?? 'Tanzania') ?></div>
            <div class="provider-card-rating">
              <div class="rating-stars"><?= renderStars((float)$p['rating']) ?></div>
              <div class="rating-score">
                <strong><?= number_format((float)$p['rating'], 1) ?></strong>
                <span>(<?= $p['total_reviews'] ?>)</span>
              </div>
            </div>
            <?php if ($p['tagline']): ?>
            <p style="font-size:.85rem;color:var(--muted);margin-bottom:8px;"><?= clean(truncate($p['tagline'], 70)) ?></p>
            <?php endif; ?>
            <div class="provider-card-footer">
              <span class="btn btn-outline btn-sm">View Profile</span>
            </div>
          </div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <div class="text-center mt-24">
      <a href="<?= APP_URL ?>/client/search.php" class="btn btn-outline btn-lg">Browse All Providers →</a>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- ══ HOW IT WORKS ═══════════════════════════════════ -->
<section class="section section-alt" id="how-it-works">
  <div class="container">
    <div class="section-header">
      <p class="section-eyebrow">Simple Process</p>
      <h2>How Jamila Works</h2>
      <p>Book amazing entertainment in just three easy steps.</p>
    </div>
    <div class="steps-grid">
      <div class="step-card">
        <div class="step-num">1</div>
        <h3>Search & Discover</h3>
        <p>Browse our curated list of verified MCs, DJs, and performance groups. Filter by category, location, price range, and availability date.</p>
      </div>
      <div class="step-card">
        <div class="step-num">2</div>
        <h3>Book & Confirm</h3>
        <p>Submit a booking request with your event details. Chat directly with the provider, agree on terms, and confirm your booking securely.</p>
      </div>
      <div class="step-card">
        <div class="step-num">3</div>
        <h3>Enjoy & Review</h3>
        <p>Sit back and enjoy an unforgettable event. After the performance, leave a review to help other clients make great choices.</p>
      </div>
    </div>
  </div>
</section>

<!-- ══ STATS BAR ══════════════════════════════════════ -->
<div class="stats-bar">
  <div class="container">
    <div class="stats-grid">
      <div class="stat-item">
        <div class="stat-icon">🎭</div>
        <div class="stat-content">
          <strong><?= $totalProviders ?>+</strong>
          <span>Entertainment Providers</span>
        </div>
      </div>
      <div class="stat-item">
        <div class="stat-icon">🌍</div>
        <div class="stat-content">
          <strong>50+</strong>
          <span>Cities Covered</span>
        </div>
      </div>
      <div class="stat-item">
        <div class="stat-icon">🎉</div>
        <div class="stat-content">
          <strong><?= $totalBookings ?>+</strong>
          <span>Events Powered</span>
        </div>
      </div>
      <div class="stat-item">
        <div class="stat-icon">⭐</div>
        <div class="stat-content">
          <strong>98%</strong>
          <span>Satisfaction Rate</span>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ══ TESTIMONIALS ═══════════════════════════════════ -->
<section class="section section-dark">
  <div class="container">
    <div class="section-header">
      <p class="section-eyebrow">What Clients Say</p>
      <h2>Real Reviews from Real Clients</h2>
      <p>Join thousands of satisfied clients who found their perfect entertainment on Jamila.</p>
    </div>
    <div class="testimonials-grid">
      <div class="testimonial-card">
        <p class="testimonial-quote">"Found the perfect MC for our wedding through Jamila. The booking process was so smooth and the communication was excellent. Our guests were thoroughly entertained!"</p>
        <div class="testimonial-author">
          <img src="https://ui-avatars.com/api/?name=Amina+Wanjiru&background=F59E0B&color=fff&size=64" alt="Amina" class="testimonial-avatar">
          <div>
            <div class="testimonial-name">Amina Wanjiru</div>
            <div class="testimonial-role">Wedding Planner, Dar es Salaam</div>
          </div>
        </div>
      </div>
      <div class="testimonial-card">
        <p class="testimonial-quote">"Our company event was a massive success thanks to the DJ we booked through Jamila. Professional, punctual, and absolutely amazing. Highly recommend!"</p>
        <div class="testimonial-author">
          <img src="https://ui-avatars.com/api/?name=Brian+Odhiambo&background=7C3AED&color=fff&size=64" alt="Brian" class="testimonial-avatar">
          <div>
            <div class="testimonial-name">Brian Odhiambo</div>
            <div class="testimonial-role">HR Manager, Mombasa</div>
          </div>
        </div>
      </div>
      <div class="testimonial-card">
        <p class="testimonial-quote">"The performance group we hired through Jamila absolutely blew everyone away at our product launch. Seamless booking, secure payment, and world-class talent."</p>
        <div class="testimonial-author">
          <img src="https://ui-avatars.com/api/?name=Grace+Kioko&background=10B981&color=fff&size=64" alt="Grace" class="testimonial-avatar">
          <div>
            <div class="testimonial-name">Grace Kioko</div>
            <div class="testimonial-role">Events Director, Kisumu</div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ══ CTA ════════════════════════════════════════════ -->
<section class="cta-section">
  <div class="container">
    <h2>Ready to Make Your Event Unforgettable?</h2>
    <p>Join Jamila today — whether you're looking to book amazing talent or showcase your entertainment skills.</p>
    <div class="cta-buttons">
      <a href="<?= APP_URL ?>/auth/register.php" class="btn btn-secondary btn-lg">Book Entertainment</a>
      <a href="<?= APP_URL ?>/auth/register.php?type=provider" class="btn btn-outline-white btn-lg">Join as Provider</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
