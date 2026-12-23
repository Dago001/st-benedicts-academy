<?php
// admin/gallery.php - Gallery Management
require_once '../config/config.php';
require_once '../config/security.php';

Security::requireRole('admin');

$pageTitle = 'Gallery Management';
$extraCSS = ['admin.css', 'dashboard.css'];
$extraJS = ['gallery.js', 'dropzone.js'];

$db = db();
[$message, $messageType] = flash_get();

$action = $_GET['action'] ?? 'list';
$id = isset($_POST['id']) ? (int)$_POST['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : null);
$galleryDir = UPLOAD_PATH . 'gallery/';
if (!is_dir($galleryDir)) {
    @mkdir($galleryDir, 0755, true);
}

/** Remove a gallery file by bare file name only (never a path). */
$removeFile = function ($name) use ($galleryDir) {
    if ($name && basename($name) === $name && is_file($galleryDir . $name)) {
        @unlink($galleryDir . $name);
    }
};

$isAjaxUpload = ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['ajax'] ?? '') === '1' || ($_GET['ajax'] ?? '') === '1'));

// Handle form submissions (before header.php so JSON responses & flash redirects work cleanly)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if (empty($_POST) && empty($_FILES) && $contentLength > 0) {
        $maxPost = ini_get('post_max_size') ?: '8M';
        $message = "The selected photo(s) exceeded the server upload size limit ({$maxPost}). Please choose smaller images or upload fewer at a time.";
        $messageType = 'error';
        if ($isAjaxUpload) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'message' => $message]);
            exit;
        }
    } elseif (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = 'Your session security token expired. Please refresh the page and try again.';
        $messageType = 'error';
        if ($isAjaxUpload) {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => $message]);
            exit;
        }
    } else {
        $postAction = $_POST['action'] ?? '';
        $title = Security::sanitize($_POST['title'] ?? '');
        $description = Security::sanitize($_POST['description'] ?? '');
        $category = Security::sanitize($_POST['category'] ?? 'general') ?: 'general';
        $is_published = isset($_POST['is_published']) ? 1 : 0;

        if (in_array($postAction, ['upload', 'update'], true) && ($title === '' || mb_strlen($title) > 200 || mb_strlen($category) > 50)) {
            $message = 'Please enter a title (max 200 characters) and a short category';
            $messageType = 'error';
            $postAction = '';
        }

        switch ($postAction) {
            case 'upload':
                // Support both multi-file images[] and single-file image uploads
                $fileList = [];
                if (isset($_FILES['images']) && is_array($_FILES['images']['name'])) {
                    $countFiles = count($_FILES['images']['name']);
                    for ($fi = 0; $fi < $countFiles; $fi++) {
                        if ($_FILES['images']['error'][$fi] === UPLOAD_ERR_NO_FILE) continue;
                        $fileList[] = [
                            'name'     => $_FILES['images']['name'][$fi],
                            'type'     => $_FILES['images']['type'][$fi],
                            'tmp_name' => $_FILES['images']['tmp_name'][$fi],
                            'error'    => $_FILES['images']['error'][$fi],
                            'size'     => $_FILES['images']['size'][$fi],
                        ];
                    }
                } elseif (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $fileList[] = $_FILES['image'];
                }

                if (empty($fileList)) {
                    $message = 'Please select at least one image to upload.';
                    $messageType = 'error';
                    break;
                }

                $uploadedCount = 0;
                $failedNames = [];
                $totalSelected = count($fileList);
                $batchTotal = max($totalSelected, (int)($_POST['batch_total'] ?? $totalSelected));
                $batchIndex = max(1, (int)($_POST['batch_index'] ?? 1));
                foreach ($fileList as $idx => $singleFile) {
                    $upload = Security::validateFileUpload($singleFile, ['jpg', 'jpeg', 'png', 'gif']);
                    if (!$upload['valid']) {
                        $failedNames[] = basename((string)$singleFile['name']) . ' (' . $upload['message'] . ')';
                        continue;
                    }
                    $filename = 'gallery_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $upload['extension'];
                    $thumbnail = 'thumb_' . $filename;
                    if (!move_uploaded_file($singleFile['tmp_name'], $galleryDir . $filename)) {
                        $failedNames[] = basename((string)$singleFile['name']) . ' (move failed)';
                        continue;
                    }
                    @chmod($galleryDir . $filename, 0644);
                    Security::createThumbnail($galleryDir . $filename, $galleryDir . $thumbnail, 400);
                    $seqNum = $totalSelected > 1 ? ($idx + 1) : $batchIndex;
                    $itemTitle = $batchTotal > 1 ? ($title . ' (' . $seqNum . ')') : $title;
                    try {
                        $newId = $db->insert(
                            "INSERT INTO gallery (title, description, image_path, thumbnail_path, category, is_published, uploaded_by)
                             VALUES (?, ?, ?, ?, ?, ?, ?)",
                            [$itemTitle, $description, $filename, $thumbnail, $category, $is_published, $_SESSION['user_id']]
                        );
                        Security::logAudit('UPLOADED_IMAGE', 'gallery', $newId);
                        $uploadedCount++;
                    } catch (Exception $e) {
                        $removeFile($filename);
                        $removeFile($thumbnail);
                        $failedNames[] = basename((string)$singleFile['name']) . ' (save error)';
                    }
                }

                if ($uploadedCount > 0 && empty($failedNames)) {
                    $message = $uploadedCount === 1
                        ? 'Image uploaded successfully.'
                        : "{$uploadedCount} images uploaded successfully.";
                    $messageType = 'success';
                } elseif ($uploadedCount > 0) {
                    $message = "{$uploadedCount} image(s) uploaded. Skipped: " . implode(', ', $failedNames);
                    $messageType = 'warning';
                } else {
                    $message = 'Upload failed: ' . implode(', ', $failedNames);
                    $messageType = 'error';
                }
                if ($isAjaxUpload) {
                    header('Content-Type: application/json');
                    echo json_encode([
                        'ok' => $uploadedCount > 0,
                        'uploaded' => $uploadedCount,
                        'failed' => $failedNames,
                        'message' => $message,
                    ]);
                    exit;
                }
                break;

            case 'update':
                try {
                    if (!$id || !$db->getRow('SELECT id FROM gallery WHERE id = ?', [$id])) {
                        throw new Exception('Image not found');
                    }
                    $db->query(
                        "UPDATE gallery SET title = ?, description = ?, category = ?, is_published = ? WHERE id = ?",
                        [$title, $description, $category, $is_published, $id]
                    );
                    Security::logAudit('UPDATED_IMAGE', 'gallery', $id);
                    $message = 'Image updated successfully';
                    $messageType = 'success';
                } catch (Exception $e) {
                    $message = 'Error: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;

            case 'delete':
                try {
                    $image = $id ? $db->getRow("SELECT image_path, thumbnail_path FROM gallery WHERE id = ?", [$id]) : null;
                    if (!$image) {
                        throw new Exception('Image not found');
                    }
                    $db->query("DELETE FROM gallery WHERE id = ?", [$id]);
                    $removeFile($image['image_path']);
                    $removeFile($image['thumbnail_path']);
                    Security::logAudit('DELETED_IMAGE', 'gallery', $id);
                    $message = 'Image deleted successfully';
                    $messageType = 'success';
                } catch (Exception $e) {
                    $message = 'Error: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;

            case 'bulk_delete':
                $ids = $_POST['ids'] ?? [];
                if (!is_array($ids)) $ids = explode(',', (string)$ids);
                $ids = array_values(array_filter(array_map('intval', $ids)));
                if (!$ids) {
                    $message = 'No images selected';
                    $messageType = 'error';
                    break;
                }
                try {
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $images = $db->getRows("SELECT image_path, thumbnail_path FROM gallery WHERE id IN ($placeholders)", $ids);
                    $db->query("DELETE FROM gallery WHERE id IN ($placeholders)", $ids);
                    foreach ($images as $img) {
                        $removeFile($img['image_path']);
                        $removeFile($img['thumbnail_path']);
                    }
                    Security::logAudit('BULK_DELETED_IMAGES', 'gallery');
                    $message = 'Selected images deleted successfully';
                    $messageType = 'success';
                } catch (Exception $e) {
                    $message = 'Error: ' . $e->getMessage();
                    $messageType = 'error';
                }
                break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $messageType === 'success') {
    flash_redirect($message, 'success', BASE_URL . '/admin/gallery');
}

include __DIR__ . '/../includes/header.php';

// Get gallery images with pagination
$page = page_param('p');
$limit = 20;
$offset = ($page - 1) * $limit;

$totalImages = $db->getRow("SELECT COUNT(*) as count FROM gallery")['count'];
$totalPages = max(1, (int)ceil($totalImages / $limit));

$images = $db->getRows(
    "SELECT g.*, u.first_name, u.last_name
     FROM gallery g
     JOIN users u ON g.uploaded_by = u.id
     ORDER BY g.uploaded_at DESC
     LIMIT ? OFFSET ?",
    [$limit, $offset]
);

// Get categories for filter
$categories = $db->getRows("SELECT DISTINCT category FROM gallery ORDER BY category");
?>

<div class="dashboard-container">
    <?php render_sidebar('admin'); ?>

    <main class="dashboard-main">
        <div class="dashboard-header">
            <div class="page-title-stack">
                <nav class="erp-breadcrumb" aria-label="Breadcrumb"><a href="<?php echo e(Security::dashboardUrl()); ?>"><?php echo e(Security::roleTitle()); ?> Portal</a> <span aria-hidden="true">/</span> <span aria-current="page">Gallery Management</span></nav>
                <h1>Gallery Management</h1>
            </div>
            <div class="header-right-cluster">
                <?php echo render_user_dropdown(); ?>
            </div>
        </div>
        <div class="erp-page-toolbar">
            <button class="btn btn-sm btn-primary" onclick="showUploadModal()">
                <i class="fas fa-upload"></i> Upload Images
            </button>
            <button class="btn btn-sm btn-outline" onclick="toggleBulkDelete()">
                <i class="fas fa-trash"></i> Bulk Delete
            </button>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-<?php echo e($messageType); ?> alert-dismissible">
            <i class="fas <?php echo $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
            <?php echo e($message); ?>
            <button type="button" class="close" onclick="this.parentElement.remove()">&times;</button>
        </div>
        <?php endif; ?>

        <!-- Upload Modal -->
        <div id="uploadModal" class="modal" role="dialog" aria-modal="true" style="display: none;">
            <div class="modal-content modal-lg">
                <div class="modal-header">
                    <h3>Upload Images</h3>
                    <button type="button" class="close" onclick="closeModal('uploadModal')">&times;</button>
                </div>
                <form method="POST" enctype="multipart/form-data" id="galleryUploadForm">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                        <input type="hidden" name="action" value="upload">

                        <div class="form-group">
                            <label for="title">Title</label>
                            <input type="text" id="title" name="title" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" class="form-control" rows="3"></textarea>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label for="category">Category</label>
                                <select id="category" name="category" class="form-control">
                                    <option value="general">General</option>
                                    <option value="events">Events</option>
                                    <option value="sports">Sports</option>
                                    <option value="academic">Academic</option>
                                    <option value="graduation">Graduation</option>
                                    <option value="facilities">Facilities</option>
                                </select>
                            </div>

                            <div class="form-group col-md-6">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="is_published" value="1" checked>
                                    Publish immediately
                                </label>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="image">Select Image(s) — You can select multiple photos at once</label>
                            <input type="file" id="image" name="images[]" class="form-control"
                                   accept="image/*" multiple required onchange="previewImage(this)">
                            <small class="form-text">Hold Ctrl / Cmd or Shift to select multiple pictures at once. Max 5MB per photo (JPG, PNG, GIF).</small>
                        </div>

                        <div id="imagePreview" class="image-preview" style="display: none; margin-top:10px;">
                            <div id="previewCountBadge" style="font-size:0.8rem; font-weight:700; color:#001440; margin-bottom:8px;"></div>
                            <div id="previewGrid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(88px, 1fr)); gap:8px;"></div>
                        </div>

                        <div id="uploadProgressWrap" style="display: none; margin-top: 14px; padding: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
                            <div id="uploadProgressText" style="font-size: 0.85rem; font-weight: 600; color: #001440; margin-bottom: 6px;">Uploading...</div>
                            <div style="width: 100%; height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden;">
                                <div id="uploadProgressBar" style="width: 0%; height: 100%; background: #001440; transition: width 0.2s ease;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" id="uploadCancelBtn" onclick="closeModal('uploadModal')">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="uploadSubmitBtn">Upload</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Gallery Grid -->
        <div class="card">
            <div class="card-header">
                <h3>Gallery Images</h3>
                <div class="card-tools">
                    <select id="categoryFilter" class="form-control" style="width: 150px;" onchange="filterByCategory()">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat['category']); ?>">
                            <?php echo ucfirst(htmlspecialchars($cat['category'])); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="card-body">
                <?php if (!empty($images)): ?>
                <div class="gallery-grid">
                    <?php foreach ($images as $image):
                        $thumbFile = !empty($image['thumbnail_path']) && is_file($galleryDir . basename($image['thumbnail_path']))
                            ? basename($image['thumbnail_path'])
                            : basename((string)($image['image_path'] ?? ''));
                    ?>
                    <div class="gallery-item"
                         data-id="<?php echo (int)$image['id']; ?>"
                         data-title="<?php echo e($image['title']); ?>"
                         data-description="<?php echo e($image['description'] ?? ''); ?>"
                         data-category="<?php echo e($image['category']); ?>"
                         data-published="<?php echo !empty($image['is_published']) ? '1' : '0'; ?>">
                        <div class="gallery-image">
                            <img src="<?php echo BASE_URL; ?>/uploads/gallery/<?php echo e($thumbFile); ?>"
                                 alt="<?php echo htmlspecialchars($image['title']); ?>">
                            <input type="checkbox" class="gallery-select" value="<?php echo e($image['id']); ?>" aria-label="Select image">
                            <div class="gallery-actions">
                                <button type="button" class="btn-icon" onclick="editImage(<?php echo (int)$image['id']; ?>)" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button type="button" class="btn-icon text-danger" onclick="deleteImage(<?php echo (int)$image['id']; ?>)" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                                <a href="<?php echo BASE_URL; ?>/uploads/gallery/<?php echo e(basename((string)$image['image_path'])); ?>"
                                   class="btn-icon" target="_blank" title="View Full Size">
                                    <i class="fas fa-external-link-alt"></i>
                                </a>
                            </div>
                        </div>
                        <div class="gallery-info">
                            <h4><?php echo htmlspecialchars($image['title']); ?></h4>
                            <p><?php echo htmlspecialchars($image['description']); ?></p>
                            <div class="gallery-meta">
                                <span class="badge badge-<?php echo $image['is_published'] ? 'success' : 'secondary'; ?>">
                                    <?php echo $image['is_published'] ? 'Published' : 'Draft'; ?>
                                </span>
                                <span class="badge badge-info"><?php echo e(ucfirst($image['category'])); ?></span>
                                <small>Uploaded by <?php echo htmlspecialchars($image['first_name']); ?></small>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Bulk Delete Bar -->
                <div id="bulkDeleteBar" class="bulk-delete-bar" style="display: none;">
                    <span><span id="selectedCount">0</span> image(s) selected</span>
                    <button class="btn btn-danger btn-sm" onclick="bulkDelete()">
                        <i class="fas fa-trash"></i> Delete Selected
                    </button>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="?p=<?php echo e($i); ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo e($i); ?>
                    </a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>

                <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    No images in gallery. Click "Upload Images" to add some.
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<!-- Edit Modal -->
<div id="editModal" class="modal" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Edit Image</h3>
            <button type="button" class="close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <form method="POST" id="editForm">
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_id">

                <div class="form-group">
                    <label for="edit_title">Title</label>
                    <input type="text" id="edit_title" name="title" class="form-control" required>
                </div>

                <div class="form-group">
                    <label for="edit_description">Description</label>
                    <textarea id="edit_description" name="description" class="form-control" rows="3"></textarea>
                </div>

                <div class="form-group">
                    <label for="edit_category">Category</label>
                    <select id="edit_category" name="category" class="form-control">
                        <option value="general">General</option>
                        <option value="events">Events</option>
                        <option value="sports">Sports</option>
                        <option value="academic">Academic</option>
                        <option value="graduation">Graduation</option>
                        <option value="facilities">Facilities</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_published" id="edit_published" value="1">
                        Published
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Update</button>
            </div>
        </form>
    </div>
</div>

<!-- Bulk Delete Form -->
<form method="POST" id="bulkDeleteForm" style="display: none;">
    <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
    <input type="hidden" name="action" value="bulk_delete">
    <input type="hidden" name="ids" id="bulkIds">
</form>

<style>
.gallery-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 20px;
}

.gallery-item {
    background: white;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    transition: transform 0.3s ease;
}

.gallery-item:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.gallery-image {
    position: relative;
    height: 180px;
    overflow: hidden;
}

.gallery-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.gallery-actions {
    position: absolute;
    top: 10px;
    right: 10px;
    display: flex;
    gap: 5px;
    opacity: 1;
    transition: opacity 0.2s ease;
}

.gallery-item:hover .gallery-actions {
    opacity: 1;
}

.gallery-actions .btn-icon {
    background: rgba(255,255,255,0.9);
    width: 30px;
    height: 30px;
    font-size: 14px;
}

.gallery-select {
    position: absolute;
    top: 10px;
    left: 10px;
    width: 20px;
    height: 20px;
    cursor: pointer;
    z-index: 2;
    accent-color: #001440;
}

#uploadModal.modal,
#editModal.modal {
    position: fixed !important;
    inset: 0 !important;
    z-index: 100000 !important;
    background: rgba(0, 11, 38, 0.72) !important;
    backdrop-filter: blur(5px) !important;
    opacity: 1 !important;
    overflow-y: auto !important;
    padding: 28px 16px !important;
}

#uploadModal .modal-content,
#editModal .modal-content {
    background: #ffffff !important;
    max-width: 540px !important;
    margin: 30px auto !important;
    border-radius: 14px !important;
    overflow: hidden !important;
    box-shadow: 0 24px 60px rgba(0, 11, 38, 0.4) !important;
    opacity: 1 !important;
}

#uploadModal .modal-header,
#editModal .modal-header {
    background: #f8fafc !important;
    padding: 16px 20px !important;
    border-bottom: 1px solid #e5eaf2 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
}

#uploadModal .modal-body,
#editModal .modal-body {
    background: #ffffff !important;
    padding: 18px 20px !important;
}

#uploadModal .modal-footer,
#editModal .modal-footer {
    background: #f8fafc !important;
    padding: 14px 20px !important;
    border-top: 1px solid #e5eaf2 !important;
    display: flex !important;
    justify-content: flex-end !important;
    gap: 10px !important;
}

.gallery-info {
    padding: 12px;
}

.gallery-info h4 {
    font-size: 14px;
    margin-bottom: 5px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.gallery-info p {
    font-size: 12px;
    color: #666;
    margin-bottom: 8px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.gallery-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    align-items: center;
    font-size: 11px;
}

.gallery-meta small {
    color: #999;
    margin-left: auto;
}

.image-preview {
    margin-top: 15px;
    text-align: center;
}

.image-preview img {
    max-width: 100%;
    max-height: 300px;
    border-radius: 5px;
    border: 2px solid #ddd;
}

.bulk-delete-bar {
    position: fixed;
    bottom: 20px;
    left: 50%;
    transform: translateX(-50%);
    background: white;
    padding: 15px 30px;
    border-radius: 50px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.2);
    display: flex;
    align-items: center;
    gap: 20px;
    z-index: 1000;
    border: 2px solid #dc3545;
}

@media (max-width: 768px) {
    .gallery-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 480px) {
    .gallery-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<script nonce="<?php echo CSP_NONCE; ?>">
let selectedImages = [];

function showUploadModal() {
    document.getElementById('uploadModal').style.display = 'block';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

function previewImage(input) {
    const preview = document.getElementById('imagePreview');
    const grid = document.getElementById('previewGrid');
    const countBadge = document.getElementById('previewCountBadge');
    if (!preview || !grid) return;

    grid.innerHTML = '';
    if (input.files && input.files.length > 0) {
        const files = Array.from(input.files);
        if (countBadge) {
            countBadge.textContent = files.length + (files.length === 1 ? ' photo selected' : ' photos selected');
        }
        files.forEach(function (file) {
            const reader = new FileReader();
            reader.onload = function (e) {
                const img = document.createElement('img');
                img.src = e.target.result;
                img.alt = file.name;
                img.style.width = '100%';
                img.style.height = '76px';
                img.style.objectFit = 'cover';
                img.style.borderRadius = '8px';
                img.style.border = '1px solid #cbd5e1';
                grid.appendChild(img);
            };
            reader.readAsDataURL(file);
        });
        preview.style.display = 'block';
    } else {
        preview.style.display = 'none';
    }
}

function editImage(id) {
    const card = document.querySelector('.gallery-item[data-id="' + id + '"]');
    if (!card) return;
    document.getElementById('edit_id').value = id;
    document.getElementById('edit_title').value = card.dataset.title || '';
    document.getElementById('edit_description').value = card.dataset.description || '';
    document.getElementById('edit_category').value = card.dataset.category || 'general';
    document.getElementById('edit_published').checked = card.dataset.published === '1';
    document.getElementById('editModal').style.display = 'block';
}

function deleteImage(id) {
    if (confirm('Are you sure you want to delete this image?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="${id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Gallery selection for bulk delete
document.querySelectorAll('.gallery-select').forEach(cb => {
    cb.addEventListener('change', updateBulkDeleteBar);
});

function updateBulkDeleteBar() {
    selectedImages = Array.from(document.querySelectorAll('.gallery-select:checked')).map(cb => cb.value);
    const bar = document.getElementById('bulkDeleteBar');
    const countSpan = document.getElementById('selectedCount');

    if (selectedImages.length > 0) {
        countSpan.textContent = selectedImages.length;
        bar.style.display = 'flex';
    } else {
        bar.style.display = 'none';
    }
}

function toggleBulkDelete() {
    document.querySelectorAll('.gallery-select').forEach(cb => {
        cb.checked = !cb.checked;
    });
    updateBulkDeleteBar();
}

function bulkDelete() {
    if (selectedImages.length === 0) return;

    if (confirm(`Delete ${selectedImages.length} selected images?`)) {
        document.getElementById('bulkIds').value = selectedImages.join(',');
        document.getElementById('bulkDeleteForm').submit();
    }
}

function filterByCategory() {
    const category = document.getElementById('categoryFilter').value.toLowerCase();
    const items = document.querySelectorAll('.gallery-item');

    items.forEach(item => {
        const itemCategory = item.dataset.category?.toLowerCase() || '';
        if (!category || itemCategory === category) {
            item.style.display = '';
        } else {
            item.style.display = 'none';
        }
    });
}

// Close modals when clicking outside
window.onclick = function(event) {
    const uploadModal = document.getElementById('uploadModal');
    const editModal = document.getElementById('editModal');

    if (event.target === uploadModal) {
        uploadModal.style.display = 'none';
    }
    if (event.target === editModal) {
        editModal.style.display = 'none';
    }
}

// Client-side image optimizer: automatically resizes/compresses large photos (>1.2MB or >1920px)
// so high-res PNGs and phone photos never hit shared-hosting upload_max_filesize limits.
function optimizeImageForUpload(file) {
    return new Promise(function (resolve) {
        if (!file || !file.type || file.type === 'image/gif' || !file.type.startsWith('image/')) {
            return resolve(file);
        }
        if (file.size <= 1200 * 1024) {
            return resolve(file);
        }
        const img = new Image();
        const url = URL.createObjectURL(file);
        img.onload = function () {
            URL.revokeObjectURL(url);
            const maxDim = 1920;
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
            if (!ctx) return resolve(file);
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, w, h);
            ctx.drawImage(img, 0, 0, w, h);
            canvas.toBlob(function (blob) {
                if (!blob || blob.size >= file.size) return resolve(file);
                const baseName = file.name.replace(/\.[^.]+$/, '');
                resolve(new File([blob], baseName + '.jpg', { type: 'image/jpeg' }));
            }, 'image/jpeg', 0.86);
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            resolve(file);
        };
        img.src = url;
    });
}

// Sequential multi-image upload so large batches never exceed PHP post_max_size
const galleryUploadForm = document.getElementById('galleryUploadForm');
if (galleryUploadForm && window.fetch && window.FormData) {
    galleryUploadForm.addEventListener('submit', async function (e) {
        const fileInput = document.getElementById('image');
        const files = fileInput && fileInput.files ? Array.from(fileInput.files) : [];
        if (files.length === 0) return;

        e.preventDefault();
        const submitBtn = document.getElementById('uploadSubmitBtn');
        const cancelBtn = document.getElementById('uploadCancelBtn');
        const progressWrap = document.getElementById('uploadProgressWrap');
        const progressText = document.getElementById('uploadProgressText');
        const progressBar = document.getElementById('uploadProgressBar');

        const csrfToken = galleryUploadForm.querySelector('input[name="csrf_token"]').value;
        const title = document.getElementById('title').value.trim();
        const description = document.getElementById('description').value.trim();
        const category = document.getElementById('category').value;
        const isPublished = galleryUploadForm.querySelector('input[name="is_published"]').checked;

        if (!title) {
            alert('Please enter a title before uploading.');
            return;
        }

        if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Uploading...'; }
        if (cancelBtn) cancelBtn.disabled = true;
        if (progressWrap) progressWrap.style.display = 'block';

        let uploaded = 0;
        const errors = [];
        for (let i = 0; i < files.length; i++) {
            const pct = Math.round(((i) / files.length) * 100);
            if (progressText) progressText.textContent = `Uploading photo ${i + 1} of ${files.length}: ${files[i].name}`;
            if (progressBar) progressBar.style.width = pct + '%';

            const readyFile = await optimizeImageForUpload(files[i]);

            const fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('action', 'upload');
            fd.append('ajax', '1');
            fd.append('title', title);
            fd.append('description', description);
            fd.append('category', category);
            if (isPublished) fd.append('is_published', '1');
            fd.append('batch_total', String(files.length));
            fd.append('batch_index', String(i + 1));
            fd.append('images[]', readyFile, readyFile.name);

            try {
                const resp = await fetch('<?php echo BASE_URL; ?>/admin/gallery?ajax=1', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const data = await resp.json();
                if (data && data.ok) {
                    uploaded += (data.uploaded || 1);
                } else {
                    errors.push((data && data.message) ? data.message : `${files[i].name} failed`);
                }
            } catch (err) {
                errors.push(`${files[i].name} (network or file size error)`);
            }
        }

        if (progressBar) progressBar.style.width = '100%';
        if (errors.length === 0) {
            if (progressText) progressText.textContent = `Done! ${uploaded} photo(s) uploaded successfully.`;
            window.location.href = '<?php echo BASE_URL; ?>/admin/gallery';
        } else {
            if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = 'Upload'; }
            if (cancelBtn) cancelBtn.disabled = false;
            alert(`Uploaded ${uploaded} of ${files.length} photo(s).\n\nIssues:\n- ` + errors.join('\n- '));
            if (uploaded > 0) {
                window.location.href = '<?php echo BASE_URL; ?>/admin/gallery';
            }
        }
    });
}
</script>

<?php
include '../includes/footer.php';
?>