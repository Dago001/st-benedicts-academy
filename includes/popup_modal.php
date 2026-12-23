<?php
// includes/popup_modal.php — Animated Public Website Announcement Pop-Up
// Rendered exclusively on public pages (never inside authenticated portals).
if (defined('NO_CHATBOT') || !empty($isBackendPortal) || Security::isLoggedIn()) {
    return;
}

$activePopup = null;
try {
    $pdb = Database::getInstance();
    $isHome = !empty($isLandingPage);
    $scopeSql = $isHome ? "display_pages IN ('home', 'all')" : "display_pages = 'all'";
    $activePopup = $pdb->getRow(
        "SELECT * FROM website_popups
         WHERE is_active = 1
           AND {$scopeSql}
           AND (starts_at IS NULL OR starts_at <= CURDATE())
           AND (ends_at IS NULL OR ends_at >= CURDATE())
         ORDER BY id DESC
         LIMIT 1"
    );
} catch (Throwable $e) {
    $activePopup = null;
}

if (!$activePopup) {
    return;
}

$popId       = (int)$activePopup['id'];
$popTitle    = (string)$activePopup['title'];
$popBadge    = (string)($activePopup['badge_text'] ?? '');
$popMsg      = (string)($activePopup['message'] ?? '');
$popBtnText  = (string)($activePopup['button_text'] ?? '');
$popBtnUrl   = (string)($activePopup['button_url'] ?? '');
$popAnim     = in_array($activePopup['animation_style'] ?? '', ['zoom_bounce', 'slide_up', 'fade_scale'], true)
    ? $activePopup['animation_style'] : 'zoom_bounce';
$popDelayMs  = max(0, min(15000, (int)($activePopup['show_delay_ms'] ?? 1000)));
$popOnce     = !empty($activePopup['show_once_per_session']);

$popImgUrl = '';
if (!empty($activePopup['image_path'])) {
    $safeImg = basename($activePopup['image_path']);
    if (is_file(UPLOAD_PATH . 'popups/' . $safeImg)) {
        $popImgUrl = BASE_URL . '/uploads/popups/' . rawurlencode($safeImg);
    }
}

$resolvedUrl = '';
if ($popBtnUrl !== '') {
    $resolvedUrl = preg_match('#^https?://#i', $popBtnUrl)
        ? $popBtnUrl
        : (rtrim(BASE_URL, '/') . '/' . ltrim($popBtnUrl, '/'));
}
?>
<style>
.stb-popup-backdrop {
    position: fixed;
    inset: 0;
    z-index: 100002;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 18px;
    background: rgba(0, 11, 38, 0.72);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    opacity: 0;
    transition: opacity 0.3s ease;
}
.stb-popup-backdrop.is-visible {
    display: flex;
    opacity: 1;
}
.stb-popup-card {
    position: relative;
    width: 100%;
    max-width: 620px;
    max-height: 92vh;
    overflow-y: auto;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 28px 72px rgba(0, 11, 38, 0.45), 0 0 0 1px rgba(212, 160, 23, 0.35);
    will-change: transform, opacity;
}
.stb-popup-backdrop.is-visible .stb-popup-card.anim-zoom_bounce {
    animation: stbPopZoomBounce 0.55s cubic-bezier(0.34, 1.56, 0.64, 1) forwards;
}
.stb-popup-backdrop.is-visible .stb-popup-card.anim-slide_up {
    animation: stbPopSlideUp 0.45s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}
.stb-popup-backdrop.is-visible .stb-popup-card.anim-fade_scale {
    animation: stbPopFadeScale 0.4s ease-out forwards;
}
@keyframes stbPopZoomBounce {
    0%   { opacity: 0; transform: scale(0.76) translateY(24px); }
    100% { opacity: 1; transform: scale(1) translateY(0); }
}
@keyframes stbPopSlideUp {
    0%   { opacity: 0; transform: translateY(48px); }
    100% { opacity: 1; transform: translateY(0); }
}
@keyframes stbPopFadeScale {
    0%   { opacity: 0; transform: scale(0.94); }
    100% { opacity: 1; transform: scale(1); }
}
.stb-popup-close {
    position: absolute;
    top: 12px;
    right: 12px;
    z-index: 3;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.35);
    background: rgba(0, 20, 64, 0.84);
    color: #ffffff;
    font-size: 1.25rem;
    line-height: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: transform 0.18s ease, background-color 0.18s ease;
}
.stb-popup-close:hover {
    background: #660033;
    transform: rotate(90deg);
}
.stb-popup-media {
    position: relative;
    background: #ffffff;
    overflow: hidden;
    text-align: center;
}
.stb-popup-media img {
    width: 100%;
    height: auto;
    max-height: 68vh;
    object-fit: contain;
    display: block;
    margin: 0 auto;
}
.stb-popup-body {
    padding: 16px 22px 20px;
    text-align: center;
}
.stb-popup-title {
    margin: 0 0 8px;
    font-size: clamp(1.1rem, 2.2vw, 1.35rem);
    font-weight: 800;
    color: #001440;
    line-height: 1.25;
}
.stb-popup-text {
    margin: 0 0 14px;
    font-size: 0.9rem;
    color: #475569;
    line-height: 1.55;
}
.stb-popup-actions {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    flex-wrap: wrap;
}
.stb-popup-cta {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 20px;
    border-radius: 8px;
    background: linear-gradient(135deg, #001440 0%, #660033 100%);
    color: #ffffff !important;
    font-weight: 600;
    font-size: 0.88rem;
    text-decoration: none;
    box-shadow: 0 6px 16px rgba(0, 20, 64, 0.22);
    transition: transform 0.18s ease, box-shadow 0.18s ease;
}
.stb-popup-cta:hover {
    transform: translateY(-1px);
    box-shadow: 0 10px 22px rgba(102, 0, 51, 0.28);
}
.stb-popup-dismiss {
    background: transparent;
    border: 1px solid #cbd5e1;
    color: #475569;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
}
.stb-popup-dismiss:hover {
    background: #f1f5f9;
    color: #0f172a;
}
@media (prefers-reduced-motion: reduce) {
    .stb-popup-backdrop.is-visible .stb-popup-card { animation: none !important; }
}
</style>

<div class="stb-popup-backdrop" id="stbWebsitePopup" role="dialog" aria-modal="true" aria-labelledby="stbPopupHeading"
     data-popup-id="<?php echo $popId; ?>" data-delay="<?php echo $popDelayMs; ?>" data-once="<?php echo $popOnce ? '1' : '0'; ?>">
    <div class="stb-popup-card anim-<?php echo e($popAnim); ?>">
        <button type="button" class="stb-popup-close" id="stbPopupCloseBtn" aria-label="Close announcement">&times;</button>
        <?php if ($popImgUrl !== ''): ?>
        <div class="stb-popup-media">
            <img src="<?php echo e($popImgUrl); ?>" alt="<?php echo e($popTitle); ?>">
        </div>
        <?php endif; ?>
        <div class="stb-popup-body">
            <h2 class="stb-popup-title" id="stbPopupHeading"><?php echo e($popTitle); ?></h2>
            <?php if ($popMsg !== ''): ?>
                <p class="stb-popup-text"><?php echo nl2br(e($popMsg)); ?></p>
            <?php endif; ?>
            <div class="stb-popup-actions">
                <?php if ($popBtnText !== '' && $resolvedUrl !== ''): ?>
                <a href="<?php echo e($resolvedUrl); ?>" class="stb-popup-cta">
                    <span><?php echo e($popBtnText); ?></span> <i class="fas fa-arrow-right" aria-hidden="true"></i>
                </a>
                <?php endif; ?>
                <button type="button" class="stb-popup-dismiss" id="stbPopupLaterBtn">Close</button>
            </div>
        </div>
    </div>
</div>

<script nonce="<?php echo CSP_NONCE; ?>">
(function () {
    var modal = document.getElementById('stbWebsitePopup');
    if (!modal) return;
    var popId = modal.getAttribute('data-popup-id');
    var delay = parseInt(modal.getAttribute('data-delay') || '1000', 10);
    var once  = modal.getAttribute('data-once') === '1';
    var key   = 'stb_popup_seen_' + popId;

    if (once) {
        try { if (sessionStorage.getItem(key) === '1') return; } catch (e) {}
    }

    function closePopup() {
        modal.classList.remove('is-visible');
        document.body.style.overflow = '';
        if (once) {
            try { sessionStorage.setItem(key, '1'); } catch (e) {}
        }
    }

    setTimeout(function () {
        modal.classList.add('is-visible');
        document.body.style.overflow = 'hidden';
    }, Math.max(0, delay));

    var closeBtn = document.getElementById('stbPopupCloseBtn');
    var laterBtn = document.getElementById('stbPopupLaterBtn');
    if (closeBtn) closeBtn.addEventListener('click', closePopup);
    if (laterBtn) laterBtn.addEventListener('click', closePopup);
    modal.addEventListener('click', function (e) { if (e.target === modal) closePopup(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('is-visible')) closePopup();
    });
})();
</script>
