<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Asset Management Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <h2 class="mb-4">Multimodal Smart Asset Manager</h2>

    <!-- Upload Form -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h6 class="card-title text-muted mb-3">Upload Media Asset (Image, PDF, or Audio)</h6>
            <form id="uploadForm" enctype="multipart/form-data" class="d-flex gap-2">
                <input type="file" name="asset" id="assetInput" class="form-control" required>
                <button type="submit" class="btn btn-primary px-4">Upload</button>
            </form>
            <div id="uploadAlert" class="mt-2"></div>
        </div>
    </div>

    <!-- Cross-Modal Search Bar -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h6 class="card-title text-muted mb-3">Semantic &amp; Cross-Modal Search</h6>
            <form id="searchForm" enctype="multipart/form-data" class="row g-2 align-items-center">
                <div class="col-md-5">
                    <input type="text" name="q" id="searchQuery" class="form-control" placeholder="Search by text description...">
                </div>
                <div class="col-md-5">
                    <input type="file" name="query_image" id="searchImage" accept="image/jpeg,image/png,image/webp" class="form-control">
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-dark">Search</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Asset Library Header -->
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="mb-0">Asset Library</h5>
        <button id="resetSearchBtn" class="btn btn-sm btn-outline-secondary d-none">Show All Assets</button>
    </div>

    <!-- Assets Table -->
    <div class="table-responsive shadow-sm bg-white rounded">
        <table class="table table-bordered table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Filename</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>AI Summary / Tags</th>
                    <th class="text-end">Details</th>
                </tr>
            </thead>
            <tbody id="assetTableBody"></tbody>
        </table>
    </div>
</div>

<!-- Asset Detail Modal -->
<div class="modal fade" id="assetDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalFilename">Asset Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p><strong>MIME Type:</strong> <span id="modalMime"></span></p>
                <p class="mb-1"><strong>AI Summary:</strong></p>
                <div id="modalSummary" class="p-3 bg-light rounded mb-3"></div>
                <div id="modalTagsSection" class="mb-3 d-none">
                    <strong>Extracted Tags / Entities:</strong>
                    <div id="modalTags" class="mt-1 d-flex flex-wrap gap-1"></div>
                </div>
                <strong>Raw Extracted Metadata (JSON):</strong>
                <pre id="modalJson" class="bg-dark text-light p-3 rounded mt-1" style="max-height: 250px; overflow-y: auto;"></pre>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    let isSearchActive = false;
    let assetCache = {};
    const detailModal = new bootstrap.Modal(document.getElementById('assetDetailModal'));

    function escapeHtml(str) {
        return $('<div>').text(str ?? '').html();
    }

    function renderRows(data, showSimilarity = false) {
        let rows = '';
        data.forEach(item => {
            assetCache[item.id] = item;
            let badge = item.status === 'COMPLETED' ? 'bg-success' :
                        item.status === 'FAILED'    ? 'bg-danger'  : 'bg-warning text-dark';

            let matchBadge = (showSimilarity && item.similarity !== undefined)
                ? `<span class="badge bg-info text-dark ms-1">${(Number(item.similarity) * 100).toFixed(1)}% match</span>`
                : '';

            let actionBtn = item.status === 'COMPLETED'
                ? `<button class="btn btn-sm btn-outline-primary view-details-btn" data-id="${escapeHtml(item.id)}">Inspect</button>`
                : '';

            rows += `<tr>
                <td>${escapeHtml(item.filename)}${matchBadge}</td>
                <td>${escapeHtml(item.mime_type)}</td>
                <td><span class="badge ${badge}">${escapeHtml(item.status)}</span></td>
                <td>${item.summary ? escapeHtml(item.summary) : '<em class="text-muted">Analyzing...</em>'}</td>
                <td class="text-end">${actionBtn}</td>
            </tr>`;
        });
        $('#assetTableBody').html(rows || '<tr><td colspan="5" class="text-center text-muted py-3">No assets found.</td></tr>');
    }

    function loadAssets() {
        if (isSearchActive) return;
        $.getJSON('status.php', function(data) {
            renderRows(data, false);
        });
    }

    $('#uploadForm').on('submit', function(e) {
        e.preventDefault();
        let formData = new FormData(this);
        $.ajax({
            url: 'upload.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function() {
                $('#uploadAlert').html('<div class="alert alert-success py-1 mb-0">Uploaded! Processing asynchronously...</div>');
                $('#assetInput').val('');
                isSearchActive = false;
                $('#resetSearchBtn').addClass('d-none');
                loadAssets();
            },
            error: function(xhr) {
                let err = xhr.responseJSON ? xhr.responseJSON.error : 'Upload failed.';
                $('#uploadAlert').html('<div class="alert alert-danger py-1 mb-0">' + escapeHtml(err) + '</div>');
            }
        });
    });

    $('#searchForm').on('submit', function(e) {
        e.preventDefault();
        isSearchActive = true;
        $('#resetSearchBtn').removeClass('d-none');
        $.ajax({
            url: 'search.php',
            type: 'POST',
            data: new FormData(this),
            processData: false,
            contentType: false,
            success: function(results) {
                renderRows(results, true);
            },
            error: function(xhr) {
                let err = xhr.responseJSON ? xhr.responseJSON.error : 'Search failed.';
                $('#uploadAlert').html('<div class="alert alert-danger py-1 mb-0">' + escapeHtml(err) + '</div>');
            }
        });
    });

    $('#resetSearchBtn').on('click', function() {
        isSearchActive = false;
        $('#searchForm')[0].reset();
        $(this).addClass('d-none');
        loadAssets();
    });

    $(document).on('click', '.view-details-btn', function() {
        const asset = assetCache[$(this).data('id')];
        if (!asset) return;

        $('#modalFilename').text(asset.filename);
        $('#modalMime').text(asset.mime_type);
        $('#modalSummary').text(asset.summary || 'No summary available.');

        const meta = asset.extracted_metadata || {};
        const items = meta.tags || meta.entities || [];
        if (Array.isArray(items) && items.length > 0) {
            let pills = items.map(tag => `<span class="badge bg-secondary">${escapeHtml(tag)}</span>`).join('');
            $('#modalTags').html(pills);
            $('#modalTagsSection').removeClass('d-none');
        } else {
            $('#modalTagsSection').addClass('d-none');
        }

        $('#modalJson').text(JSON.stringify(meta, null, 2));
        detailModal.show();
    });

    loadAssets();
    setInterval(loadAssets, 3000);
});
</script>
</body>
</html>