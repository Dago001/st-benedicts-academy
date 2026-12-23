<?php
// admin/news.php - publish news stories and events shown on the public site
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';
Security::requireRole('admin');

$db = db();
$newsDir = UPLOAD_PATH . 'news/';
if (!is_dir($newsDir)) { @mkdir($newsDir, 0755, true); }
[$message, $messageType] = flash_get();
$removeImage = function ($name) use ($newsDir) {
    if ($name && basename($name) === $name && is_file($newsDir . $name)) { @unlink($newsDir . $name); }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash_redirect('Invalid security token', 'error');
    }
    if ($action === 'delete') {
        $row = $db->getRow('SELECT image_path FROM news_events WHERE id = ?', [$id]);
        if ($row) {
            $db->query('DELETE FROM news_events WHERE id = ?', [$id]);
            $removeImage($row['image_path']);
            Security::logAudit('DELETED_NEWS', 'news_events', $id);
            flash_redirect('Deleted', 'success');
        }
        flash_redirect('Item not found', 'error');
    }
    if ($action === 'save') {
        $title = Security::sanitize($_POST['title'] ?? '');
        $content = trim(str_replace("\0", '', (string)($_POST['content'] ?? '')));
        $type = $_POST['type'] ?? 'news';
        $eventDate = valid_date($_POST['event_date'] ?? '');
        $eventTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $_POST['event_time'] ?? '') ? $_POST['event_time'] . ':00' : null;
        $venue = mb_substr(Security::sanitize($_POST['venue'] ?? ''), 0, 255);
        $featured = isset($_POST['is_featured']) ? 1 : 0;
        $published = isset($_POST['is_published']) ? 1 : 0;
        if ($title === '' || mb_strlen($title) > 200 || $content === '' || !in_array($type, ['news', 'event'], true)) {
            flash_redirect('A title and content are required', 'error');
        }
        if ($type === 'event' && !$eventDate) {
            flash_redirect('Events need a valid date', 'error');
        }
        $image = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $up = Security::validateFileUpload($_FILES['image'], ['jpg', 'jpeg', 'png', 'gif']);
            if (!$up['valid']) { flash_redirect('Image rejected: ' . $up['message'], 'error'); }
            $image = 'news_' . bin2hex(random_bytes(10)) . '.' . $up['extension'];
            if (!move_uploaded_file($_FILES['image']['tmp_name'], $newsDir . $image)) { flash_redirect('Could not store the image', 'error'); }
        }
        if ($id) {
            $old = $db->getRow('SELECT image_path FROM news_events WHERE id = ?', [$id]);
            if (!$old) { $removeImage($image); flash_redirect('Item not found', 'error'); }
            $sql = 'UPDATE news_events SET title=?, content=?, type=?, event_date=?, event_time=?, venue=?, is_featured=?, is_published=?';
            $params = [$title, $content, $type, $eventDate, $eventTime, $venue ?: null, $featured, $published];
            if ($image) { $sql .= ', image_path=?'; $params[] = $image; }
            $db->query($sql . ' WHERE id=?', array_merge($params, [$id]));
            if ($image) { $removeImage($old['image_path']); }
            Security::logAudit('UPDATED_NEWS', 'news_events', $id);
        } else {
            $id = $db->insert('INSERT INTO news_events (title, content, type, event_date, event_time, venue, image_path, is_featured, is_published, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$title, $content, $type, $eventDate, $eventTime, $venue ?: null, $image, $featured, $published, $_SESSION['user_id']]);
            Security::logAudit('ADDED_NEWS', 'news_events', $id);
        }
        flash_redirect('Saved', 'success');
    }
}

$edit = isset($_GET['edit']) ? $db->getRow('SELECT * FROM news_events WHERE id = ?', [(int)$_GET['edit']]) : null;
$newsItems = $db->getRows('SELECT id, title, type, event_date, image_path, is_published, is_featured, created_at FROM news_events ORDER BY created_at DESC LIMIT 100') ?: [];

$pageTitle = 'News & Events';
$extraCSS = ['admin.css', 'dashboard.css'];
include __DIR__ . '/../includes/header.php';
dashboard_open('admin', 'News & Events', $edit ? '<a class="btn btn-secondary" href="news">Cancel edit</a>' : '');
render_alert($message, $messageType);
?>
<div class="card" style="margin-bottom: 18px; border: 1px solid #dbeafe; background: #f8fafc;">
    <div class="card-body" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; padding: 14px 18px;">
        <div style="font-size: 0.9rem; color: #334155;">
            <strong style="color: #001440;"><i class="fas fa-newspaper"></i> Live Website Sync:</strong>
            Published posts automatically appear in <strong>Latest News &amp; Events</strong> on the Home page and on the <strong>News &amp; Events</strong> page.
        </div>
        <a href="<?php echo e(BASE_URL); ?>/public/news" target="_blank" rel="noopener" class="btn btn-sm btn-outline">
            <i class="fas fa-external-link-alt"></i> View Public News Page
        </a>
    </div>
</div>
<div class="card"><div class="card-header"><h3><?php echo $edit ? 'Edit item' : 'Add news or event'; ?></h3></div><div class="card-body">
<form method="POST" enctype="multipart/form-data" id="newsPublishForm">
    <?php echo csrf_field(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?php echo (int)($edit['id'] ?? 0); ?>">
    <div class="form-row">
        <div class="form-group" style="flex:2"><label for="title">Title *</label><input class="form-control" id="title" name="title" required maxlength="200" value="<?php echo e($edit['title'] ?? ''); ?>"></div>
        <div class="form-group"><label for="type">Type</label><select class="form-control" id="type" name="type"><?php foreach (['news' => 'News', 'event' => 'Event'] as $k => $l): ?><option value="<?php echo $k; ?>" <?php echo ($edit['type'] ?? 'news') === $k ? 'selected' : ''; ?>><?php echo $l; ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="form-row">
        <div class="form-group"><label for="event_date">Event date</label><input type="date" class="form-control" id="event_date" name="event_date" value="<?php echo e($edit['event_date'] ?? ''); ?>"></div>
        <div class="form-group"><label for="event_time">Time</label><input type="time" class="form-control" id="event_time" name="event_time" value="<?php echo e(isset($edit['event_time']) ? substr($edit['event_time'], 0, 5) : ''); ?>"></div>
        <div class="form-group"><label for="venue">Venue</label><input class="form-control" id="venue" name="venue" maxlength="255" value="<?php echo e($edit['venue'] ?? ''); ?>"></div>
    </div>
    <div class="form-group"><label for="content">Content *</label><textarea class="form-control" id="content" name="content" rows="6" required><?php echo e($edit['content'] ?? ''); ?></textarea></div>
    <div class="form-group">
        <label for="image">Cover Image (JPG, PNG, GIF — large photos are automatically optimized)</label>
        <?php if (!empty($edit['image_path']) && is_file($newsDir . basename($edit['image_path']))): ?>
            <div style="margin-bottom: 8px;">
                <img src="<?php echo e(BASE_URL . '/uploads/news/' . rawurlencode(basename($edit['image_path']))); ?>" alt="" style="max-width: 180px; max-height: 110px; object-fit: cover; border-radius: 8px; border: 1px solid #cbd5e1;">
            </div>
        <?php endif; ?>
        <input type="file" class="form-control" id="image" name="image" accept="image/*">
    </div>
    <label class="checkbox-label"><input type="checkbox" name="is_published" <?php echo !$edit || $edit['is_published'] ? 'checked' : ''; ?>> Published</label>
    <label class="checkbox-label"><input type="checkbox" name="is_featured" <?php echo !empty($edit['is_featured']) ? 'checked' : ''; ?>> Featured</label>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-save"></i> Save</button></div>
</form></div></div>

<div class="card"><div class="card-header"><h3>All News &amp; Events (<?php echo count($newsItems); ?>)</h3></div><div class="card-body"><div class="table-responsive"><table class="table"><thead><tr><th>Title</th><th>Type</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($newsItems as $it): ?><tr>
    <td><strong><?php echo e($it['title']); ?></strong><?php echo !empty($it['is_featured']) ? ' <i class="fas fa-star" style="color:var(--brand-gold);" title="Featured"></i>' : ''; ?></td><td><span class="badge badge-navy"><?php echo e(ucfirst($it['type'])); ?></span></td>
    <td><?php echo e(formatDate($it['type'] === 'event' ? $it['event_date'] : $it['created_at'], 'd M Y')); ?></td>
    <td><span class="badge <?php echo !empty($it['is_published']) ? 'badge-success' : 'badge-warning'; ?>"><?php echo !empty($it['is_published']) ? 'Published' : 'Draft'; ?></span></td>
    <td class="action-buttons"><a class="btn-icon" href="?edit=<?php echo (int)$it['id']; ?>" title="Edit"><i class="fas fa-edit"></i></a>
        <a class="btn-icon" href="<?php echo e(BASE_URL); ?>/public/news-detail?id=<?php echo (int)$it['id']; ?>" target="_blank" rel="noopener" title="View"><i class="fas fa-eye"></i></a>
        <form method="POST" style="display:inline" onsubmit="return confirm('Delete this item?')"><?php echo csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
        <button class="btn-icon text-danger" type="submit" title="Delete"><i class="fas fa-trash"></i></button></form></td></tr>
<?php endforeach; ?>
<?php if (empty($newsItems)): ?><tr><td colspan="5" class="text-center text-muted">Nothing published yet.</td></tr><?php endif; ?>
</tbody></table></div></div></div>
<script nonce="<?php echo CSP_NONCE; ?>">
(function () {
    const form = document.getElementById('newsPublishForm');
    const fileInput = document.getElementById('image');
    if (!form || !fileInput || !window.DataTransfer) return;
    let optimizing = false;
    form.addEventListener('submit', function (e) {
        if (optimizing) return;
        const file = fileInput.files && fileInput.files[0];
        if (!file || !file.type || file.type === 'image/gif' || !file.type.startsWith('image/') || file.size <= 1200 * 1024) {
            return;
        }
        e.preventDefault();
        const img = new Image();
        const url = URL.createObjectURL(file);
        img.onload = function () {
            URL.revokeObjectURL(url);
            const maxDim = 1600;
            let w = img.naturalWidth || img.width;
            let h = img.naturalHeight || img.height;
            if (w > maxDim || h > maxDim) {
                const scale = Math.min(maxDim / w, maxDim / h);
                w = Math.max(1, Math.round(w * scale));
                h = Math.max(1, Math.round(h * scale));
            }
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            if (ctx) {
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, w, h);
                ctx.drawImage(img, 0, 0, w, h);
                canvas.toBlob(function (blob) {
                    if (blob && blob.size < file.size) {
                        const dt = new DataTransfer();
                        const base = file.name.replace(/\.[^.]+$/, '');
                        dt.items.add(new File([blob], base + '.jpg', { type: 'image/jpeg' }));
                        fileInput.files = dt.files;
                    }
                    optimizing = true;
                    form.submit();
                }, 'image/jpeg', 0.86);
            } else {
                optimizing = true;
                form.submit();
            }
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            optimizing = true;
            form.submit();
        };
        img.src = url;
    });
})();
</script>
<?php dashboard_close(); include __DIR__ . '/../includes/footer.php';
