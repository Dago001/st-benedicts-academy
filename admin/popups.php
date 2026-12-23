<?php
// admin/popups.php — Animated Public Website Pop-Ups Manager (with Image Upload & Live Preview)
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../includes/SystemSchema.php';

Security::requireRole(['super_admin', 'admin']);
SystemSchema::ensureAll();

$db = db();
$popupDir = UPLOAD_PATH . 'popups/';
if (!is_dir($popupDir)) {
    @mkdir($popupDir, 0755, true);
}

[$message, $messageType] = flash_get();

$removePopupImage = function ($name) use ($popupDir) {
    if ($name && basename($name) === $name && is_file($popupDir . $name)) {
        @unlink($popupDir . $name);
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash_redirect('Invalid security token. Please try again.', 'error', 'popups');
    }

    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'delete' && $id > 0) {
        $row = $db->getRow('SELECT image_path FROM website_popups WHERE id = ?', [$id]);
        if ($row) {
            $db->query('DELETE FROM website_popups WHERE id = ?', [$id]);
            $removePopupImage($row['image_path'] ?? '');
            Security::logAudit('DELETED_POPUP', 'website_popups', $id);
            flash_redirect('Pop-up deleted successfully.', 'success', 'popups');
        }
        flash_redirect('Pop-up not found.', 'error', 'popups');
    }

    if ($action === 'toggle' && $id > 0) {
        $row = $db->getRow('SELECT is_active FROM website_popups WHERE id = ?', [$id]);
        if ($row) {
            $next = (int)$row['is_active'] ? 0 : 1;
            $db->query('UPDATE website_popups SET is_active = ? WHERE id = ?', [$next, $id]);
            Security::logAudit('TOGGLED_POPUP', 'website_popups', $id, null, ['is_active' => $next]);
            flash_redirect($next ? 'Pop-up activated.' : 'Pop-up paused.', 'success', 'popups');
        }
        flash_redirect('Pop-up not found.', 'error', 'popups');
    }

    if ($action === 'save') {
        $title      = mb_substr(Security::sanitize($_POST['title'] ?? ''), 0, 180);
        $badgeText  = mb_substr(Security::sanitize($_POST['badge_text'] ?? ''), 0, 80);
        $bodyText   = trim(str_replace("\0", '', (string)($_POST['message'] ?? '')));
        $btnText    = mb_substr(Security::sanitize($_POST['button_text'] ?? ''), 0, 80);
        $btnUrl     = mb_substr(trim((string)($_POST['button_url'] ?? '')), 0, 255);
        $animStyle  = in_array($_POST['animation_style'] ?? '', ['zoom_bounce', 'slide_up', 'fade_scale'], true)
            ? $_POST['animation_style'] : 'zoom_bounce';
        $dispPages  = in_array($_POST['display_pages'] ?? '', ['home', 'all'], true)
            ? $_POST['display_pages'] : 'home';
        $delaySec   = max(0, min(15, (float)($_POST['show_delay_sec'] ?? 1.2)));
        $delayMs    = (int)round($delaySec * 1000);
        $onceSess   = isset($_POST['show_once_per_session']) ? 1 : 0;
        $startsAt   = valid_date($_POST['starts_at'] ?? '') ?: null;
        $endsAt     = valid_date($_POST['ends_at'] ?? '') ?: null;
        $isActive   = isset($_POST['is_active']) ? 1 : 0;

        if ($title === '') {
            flash_redirect('Pop-up title is required.', 'error', 'popups');
        }
        if ($btnUrl !== '' && !preg_match('#^(https?://|/|[a-z0-9_-]+)#i', $btnUrl)) {
            flash_redirect('Button URL must be a valid link (e.g. /public/apply or https://...).', 'error', 'popups');
        }

        $imageName = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $up = Security::validateFileUpload($_FILES['image'], ['jpg', 'jpeg', 'png', 'gif']);
            if (!$up['valid']) {
                flash_redirect('Pop-up image rejected: ' . $up['message'], 'error', 'popups');
            }
            $imageName = 'popup_' . bin2hex(random_bytes(10)) . '.' . $up['extension'];
            if (!move_uploaded_file($_FILES['image']['tmp_name'], $popupDir . $imageName)) {
                flash_redirect('Could not save pop-up image.', 'error', 'popups');
            }
        }

        if ($id > 0) {
            $old = $db->getRow('SELECT image_path FROM website_popups WHERE id = ?', [$id]);
            if (!$old) {
                $removePopupImage($imageName);
                flash_redirect('Pop-up not found.', 'error', 'popups');
            }
            $sql = 'UPDATE website_popups SET title=?, badge_text=?, message=?, button_text=?, button_url=?, animation_style=?, display_pages=?, show_delay_ms=?, show_once_per_session=?, starts_at=?, ends_at=?, is_active=?';
            $params = [$title, $badgeText ?: null, $bodyText ?: null, $btnText ?: null, $btnUrl ?: null, $animStyle, $dispPages, $delayMs, $onceSess, $startsAt, $endsAt, $isActive];
            if ($imageName) {
                $sql .= ', image_path=?';
                $params[] = $imageName;
            }
            $db->query($sql . ' WHERE id=?', array_merge($params, [$id]));
            if ($imageName && !empty($old['image_path'])) {
                $removePopupImage($old['image_path']);
            }
            Security::logAudit('UPDATED_POPUP', 'website_popups', $id);
            flash_redirect('Website pop-up updated successfully.', 'success', 'popups');
        } else {
            $newId = $db->insert(
                'INSERT INTO website_popups (title, badge_text, message, image_path, button_text, button_url, animation_style, display_pages, show_delay_ms, show_once_per_session, starts_at, ends_at, is_active, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$title, $badgeText ?: null, $bodyText ?: null, $imageName, $btnText ?: null, $btnUrl ?: null, $animStyle, $dispPages, $delayMs, $onceSess, $startsAt, $endsAt, $isActive, $_SESSION['user_id'] ?? null]
            );
            Security::logAudit('CREATED_POPUP', 'website_popups', $newId);
            flash_redirect('Website pop-up published successfully!', 'success', 'popups');
        }
    }
}

$edit = isset($_GET['edit']) ? $db->getRow('SELECT * FROM website_popups WHERE id = ?', [(int)$_GET['edit']]) : null;
$popups = $db->getRows('SELECT * FROM website_popups ORDER BY is_active DESC, id DESC') ?: [];

$pageTitle = 'Website Pop-Ups';
$extraCSS  = ['admin.css', 'dashboard.css'];
include __DIR__ . '/../includes/header.php';
dashboard_open('admin', 'Website Pop-Ups', $edit ? '<a href="popups" class="btn btn-sm btn-secondary"><i class="fas fa-times"></i> Cancel Edit</a>' : '');
render_alert($message, $messageType);
?>

<div class="erp-page-inner">
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-window-restore" style="color:var(--brand-gold);"></i> <?php echo $edit ? 'Edit Animated Pop-Up' : 'Create Animated Website Pop-Up'; ?></h3>
            <button type="button" class="btn btn-sm btn-secondary" id="btnPreviewPopup">
                <i class="fas fa-eye"></i> Live Preview
            </button>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" id="popupForm">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int)($edit['id'] ?? 0); ?>">

                <div class="erp-grid-3" style="margin-bottom:14px;">
                    <div class="form-group">
                        <label for="popup_title">Pop-Up Headline *</label>
                        <input type="text" id="popup_title" name="title" class="form-control" required maxlength="180"
                               placeholder="e.g. 2026/2027 Admissions Now Open!"
                               value="<?php echo e($edit['title'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="popup_badge">Top Badge (Optional)</label>
                        <input type="text" id="popup_badge" name="badge_text" class="form-control" maxlength="80"
                               placeholder="e.g. ANNOUNCEMENT, ENROLLING NOW"
                               value="<?php echo e($edit['badge_text'] ?? 'ANNOUNCEMENT'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="popup_image">Pop-Up Flyer / Image (JPG, PNG, GIF — Max 5MB)</label>
                        <input type="file" id="popup_image" name="image" class="form-control" accept=".jpg,.jpeg,.png,.gif,image/*">
                        <?php if (!empty($edit['image_path'])): ?>
                            <small style="color:var(--text-muted);">Current image: <?php echo e($edit['image_path']); ?></small>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:14px;">
                    <label for="popup_message">Pop-Up Message / Details</label>
                    <textarea id="popup_message" name="message" class="form-control" rows="3"
                              placeholder="Write a short, compelling message shown under the image (optional if your flyer already contains the text)."><?php echo e($edit['message'] ?? ''); ?></textarea>
                </div>

                <div class="erp-grid-3" style="margin-bottom:14px;">
                    <div class="form-group">
                        <label for="popup_btn_text">Button Label (Optional)</label>
                        <input type="text" id="popup_btn_text" name="button_text" class="form-control" maxlength="80"
                               placeholder="e.g. Apply Now, Learn More"
                               value="<?php echo e($edit['button_text'] ?? 'Apply Now'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="popup_btn_url">Button Link URL (Optional)</label>
                        <input type="text" id="popup_btn_url" name="button_url" class="form-control" maxlength="255"
                               placeholder="e.g. /public/apply or https://..."
                               value="<?php echo e($edit['button_url'] ?? '/public/apply'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="popup_anim">Entrance Animation</label>
                        <select id="popup_anim" name="animation_style" class="form-control">
                            <option value="zoom_bounce" <?php echo (($edit['animation_style'] ?? 'zoom_bounce') === 'zoom_bounce') ? 'selected' : ''; ?>>Zoom Bounce (Vibrant)</option>
                            <option value="slide_up" <?php echo (($edit['animation_style'] ?? '') === 'slide_up') ? 'selected' : ''; ?>>Smooth Slide Up</option>
                            <option value="fade_scale" <?php echo (($edit['animation_style'] ?? '') === 'fade_scale') ? 'selected' : ''; ?>>Elegant Fade Scale</option>
                        </select>
                    </div>
                </div>

                <div class="erp-grid-3" style="margin-bottom:14px;">
                    <div class="form-group">
                        <label for="popup_pages">Where to Show</label>
                        <select id="popup_pages" name="display_pages" class="form-control">
                            <option value="home" <?php echo (($edit['display_pages'] ?? 'home') === 'home') ? 'selected' : ''; ?>>Landing Page Only</option>
                            <option value="all" <?php echo (($edit['display_pages'] ?? '') === 'all') ? 'selected' : ''; ?>>All Public Website Pages</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="popup_delay">Show Delay (Seconds)</label>
                        <input type="number" step="0.5" min="0" max="15" id="popup_delay" name="show_delay_sec" class="form-control"
                               value="<?php echo e(isset($edit['show_delay_ms']) ? round($edit['show_delay_ms'] / 1000, 1) : '1.0'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Schedule (Optional)</label>
                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                            <input type="date" name="starts_at" class="form-control" title="Start Date" value="<?php echo e($edit['starts_at'] ?? ''); ?>">
                            <input type="date" name="ends_at" class="form-control" title="End Date" value="<?php echo e($edit['ends_at'] ?? ''); ?>">
                        </div>
                    </div>
                </div>

                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; padding-top:8px; border-top:1px solid var(--border-default);">
                    <div style="display:flex; align-items:center; gap:18px; flex-wrap:wrap;">
                        <label style="display:inline-flex; align-items:center; gap:7px; font-weight:600; cursor:pointer;">
                            <input type="checkbox" name="is_active" <?php echo (!$edit || !empty($edit['is_active'])) ? 'checked' : ''; ?>> Active (Show on Website)
                        </label>
                        <label style="display:inline-flex; align-items:center; gap:7px; font-weight:500; cursor:pointer;">
                            <input type="checkbox" name="show_once_per_session" <?php echo (!$edit || !empty($edit['show_once_per_session'])) ? 'checked' : ''; ?>> Show once per visitor session
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> <?php echo $edit ? 'Update Pop-Up' : 'Save & Publish Pop-Up'; ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-list" style="color:var(--brand-gold);"></i> Published Website Pop-Ups</h3>
        </div>
        <div class="card-body">
            <?php if (!empty($popups)): ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>Title &amp; Badge</th>
                            <th>Display</th>
                            <th>Animation</th>
                            <th>Schedule</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($popups as $p): ?>
                        <tr>
                            <td>
                                <?php if (!empty($p['image_path']) && is_file($popupDir . basename($p['image_path']))): ?>
                                    <img src="<?php echo BASE_URL; ?>/uploads/popups/<?php echo e(basename($p['image_path'])); ?>" alt="" style="width:64px; height:44px; object-fit:cover; border-radius:6px; border:1px solid var(--border-default);">
                                <?php else: ?>
                                    <span class="badge badge-info">Text Only</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?php echo e($p['title']); ?></strong>
                                <?php if (!empty($p['badge_text'])): ?>
                                    <div style="font-size:0.74rem; color:var(--brand-burgundy); font-weight:600;"><?php echo e($p['badge_text']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $p['display_pages'] === 'all' ? 'All Public Pages' : 'Landing Page'; ?></td>
                            <td><?php echo e(ucwords(str_replace('_', ' ', $p['animation_style']))); ?></td>
                            <td>
                                <?php if (!empty($p['starts_at']) || !empty($p['ends_at'])): ?>
                                    <?php echo e($p['starts_at'] ?: 'Now'); ?> &rarr; <?php echo e($p['ends_at'] ?: 'Always'); ?>
                                <?php else: ?>
                                    Always
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?php echo !empty($p['is_active']) ? 'badge-success' : 'badge-warning'; ?>">
                                    <?php echo !empty($p['is_active']) ? 'Active' : 'Paused'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="popups?edit=<?php echo (int)$p['id']; ?>" class="btn-icon" title="Edit"><i class="fas fa-edit"></i></a>
                                    <form method="POST" style="display:inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                        <button type="submit" class="btn-icon" title="<?php echo !empty($p['is_active']) ? 'Pause Pop-Up' : 'Activate Pop-Up'; ?>">
                                            <i class="fas <?php echo !empty($p['is_active']) ? 'fa-pause' : 'fa-play'; ?>"></i>
                                        </button>
                                    </form>
                                    <form method="POST" style="display:inline" onsubmit="return confirm('Delete this pop-up permanently?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                        <button type="submit" class="btn-icon text-danger" title="Delete"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="erp-empty-state">
                <i class="fas fa-window-restore"></i>
                <p>No website pop-ups created yet. Use the form above to publish an animated announcement or admissions flyer.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Live Admin Preview Modal -->
<div id="adminPopupPreviewBackdrop" style="display:none; position:fixed; inset:0; z-index:99999; background:rgba(0,11,38,0.68); backdrop-filter:blur(7px); align-items:center; justify-content:center; padding:18px;">
    <div id="adminPopupPreviewCard" style="position:relative; width:100%; max-width:520px; background:#fff; border-radius:18px; overflow:hidden; box-shadow:0 28px 70px rgba(0,11,38,0.45); border:1px solid rgba(212,160,23,0.35);">
        <button type="button" id="closeAdminPopupPreview" aria-label="Close preview" style="position:absolute; top:12px; right:12px; z-index:2; width:34px; height:34px; border-radius:50%; border:none; background:rgba(0,20,64,0.85); color:#fff; font-size:1rem; cursor:pointer;">&times;</button>
        <div id="prevImgWrap" style="display:none; max-height:290px; overflow:hidden; background:#001440;">
            <img id="prevImgEl" src="" alt="Preview" style="width:100%; max-height:290px; object-fit:cover; display:block;">
        </div>
        <div style="padding:22px 24px 24px; text-align:center;">
            <div id="prevBadgeEl" style="display:inline-block; background:rgba(102,0,51,0.1); color:#660033; font-size:0.72rem; font-weight:800; letter-spacing:0.08em; text-transform:uppercase; padding:4px 12px; border-radius:999px; margin-bottom:10px;"></div>
            <h3 id="prevTitleEl" style="margin:0 0 8px; color:#001440; font-size:1.35rem; font-weight:800;"></h3>
            <p id="prevMsgEl" style="margin:0 0 18px; color:#475569; font-size:0.92rem; line-height:1.55;"></p>
            <a id="prevBtnEl" href="javascript:void(0)" style="display:inline-flex; align-items:center; gap:8px; background:linear-gradient(135deg,#001440,#660033); color:#fff; padding:11px 24px; border-radius:10px; font-weight:700; text-decoration:none;"></a>
        </div>
    </div>
</div>

<script nonce="<?php echo CSP_NONCE; ?>">
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnPreviewPopup');
    const backdrop = document.getElementById('adminPopupPreviewBackdrop');
    const closeBtn = document.getElementById('closeAdminPopupPreview');
    const imgInput = document.getElementById('popup_image');
    let previewDataUrl = <?php echo json_encode(!empty($edit['image_path']) ? (BASE_URL . '/uploads/popups/' . basename($edit['image_path'])) : '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    if (imgInput) {
        imgInput.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = function (ev) { previewDataUrl = ev.target.result; };
                reader.readAsDataURL(this.files[0]);
            }
        });
    }

    if (btn && backdrop) {
        btn.addEventListener('click', function () {
            const title = (document.getElementById('popup_title')?.value || 'Announcement Title').trim();
            const badge = (document.getElementById('popup_badge')?.value || '').trim();
            const msg   = (document.getElementById('popup_message')?.value || '').trim();
            const cta   = (document.getElementById('popup_btn_text')?.value || '').trim();

            document.getElementById('prevTitleEl').textContent = title;
            const bEl = document.getElementById('prevBadgeEl');
            bEl.textContent = badge;
            bEl.style.display = badge ? 'inline-block' : 'none';
            const mEl = document.getElementById('prevMsgEl');
            mEl.textContent = msg;
            mEl.style.display = msg ? 'block' : 'none';
            const cEl = document.getElementById('prevBtnEl');
            cEl.textContent = cta;
            cEl.style.display = cta ? 'inline-flex' : 'none';

            const imgWrap = document.getElementById('prevImgWrap');
            const imgEl = document.getElementById('prevImgEl');
            if (previewDataUrl) {
                imgEl.src = previewDataUrl;
                imgWrap.style.display = 'block';
            } else {
                imgWrap.style.display = 'none';
            }
            backdrop.style.display = 'flex';
        });
        closeBtn?.addEventListener('click', function () { backdrop.style.display = 'none'; });
        backdrop.addEventListener('click', function (e) { if (e.target === backdrop) backdrop.style.display = 'none'; });
    }
});
</script>

<?php
dashboard_close();
include __DIR__ . '/../includes/footer.php';
