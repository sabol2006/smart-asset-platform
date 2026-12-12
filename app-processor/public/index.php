<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Multimodal Smart Asset Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container">
        <span class="navbar-brand fw-semibold">Multimodal Smart Asset Manager</span>
        <div id="navUserControls" class="d-none d-flex align-items-center gap-3 text-white">
            <span id="usageMeter" class="badge bg-secondary"></span>
            <span id="planBadge" class="badge"></span>
            <span id="userEmailLabel" class="small text-light"></span>
            <button id="openUpgradeBtn" class="btn btn-warning btn-sm fw-semibold d-none" data-bs-toggle="modal" data-bs-target="#upgradeModal">
                Upgrade to Pro
            </button>
            <button id="logoutBtn" class="btn btn-outline-light btn-sm">Logout</button>
        </div>
    </div>
</nav>

<div class="container pb-5">

    <!-- Auth View -->
    <div id="authSection" class="row justify-content-center d-none">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h4 class="mb-3" id="authTitle">Sign In</h4>
                    <div id="authAlert" class="alert alert-danger d-none py-2 small"></div>
                    <form id="authForm">
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" id="authEmail" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" id="authPassword" class="form-control" minlength="6" required>
                        </div>
                        <button type="submit" id="authSubmitBtn" class="btn btn-primary w-100">Sign In</button>
                    </form>
                    <hr>
                    <div class="text-center small">
                        <span id="authToggleText">Need an account?</span>
                        <a href="#" id="authToggleLink">Create Free Account</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Dashboard View -->
    <div id="dashboardSection" class="d-none">
        <!-- Upload Card -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h6 class="card-title mb-3">Upload Media Asset (Image, PDF, or Audio)</h6>
                <form id="uploadForm" class="d-flex gap-2">
                    <input type="file" id="assetFile" name="asset" class="form-control" required>
                    <button type="submit" class="btn btn-primary px-4">Upload</button>
                </form>
                <div id="uploadStatus" class="alert d-none mt-3 mb-0 py-2"></div>
            </div>
        </div>

        <!-- Search Card -->
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h6 class="card-title mb-3">Semantic &amp; Cross-Modal Search</h6>
                <form id="searchForm" class="row g-2 align-items-center">
                    <div class="col-md-5">
                        <input type="text" id="searchText" name="q" class="form-control" placeholder="Search by text description...">
                    </div>
                    <div class="col-md-5">
                        <input type="file" id="searchImage" name="query_image" class="form-control" accept="image/*">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-dark w-100">Search</button>
                    </div>
                </form>
                <div id="searchHint" class="form-text mt-2"></div>
            </div>
        </div>

        <!-- Asset Library -->
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Asset Library</h5>
            <button id="showAllBtn" class="btn btn-outline-secondary btn-sm d-none">Show All Assets</button>
        </div>
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Filename</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>AI Summary / Tags</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody id="assetTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Inspect Modal -->
<div class="modal fade" id="inspectModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="inspectTitle">Asset Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p><strong>MIME Type:</strong> <span id="inspectMime"></span></p>
                <p><strong>Summary:</strong> <span id="inspectSummary"></span></p>
                <div id="inspectPills" class="mb-3"></div>
                <pre id="inspectJson" class="bg-light p-3 border rounded small mb-0"></pre>
            </div>
        </div>
    </div>
</div>

<!-- Upgrade to Pro Modal (Built-In Billing Simulator) -->
<div class="modal fade" id="upgradeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Upgrade to Smart Asset Pro</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="p-3 bg-light rounded border mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong>Pro Plan</strong>
                        <span class="fs-5 fw-bold">$19<small class="text-muted fw-normal">/mo</small></span>
                    </div>
                    <ul class="small mb-0 mt-2">
                        <li>Unlimited media asset uploads</li>
                        <li>Cross-Modal Image-to-Asset vector search</li>
                        <li>Priority Vertex AI Gemini 3.5 Flash analysis</li>
                    </ul>
                </div>
                <div id="upgradeAlert" class="alert alert-danger d-none py-2 small"></div>
                <form id="upgradeForm">
                    <div class="mb-3">
                        <label class="form-label">Test Card Number</label>
                        <input type="text" id="cardNumber" class="form-control" value="4242 4242 4242 4242" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label">Expiry</label>
                            <input type="text" class="form-control" value="12/29" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">CVC</label>
                            <input type="text" class="form-control" value="424" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-warning w-100 fw-semibold">Pay $19.00 &amp; Unlock Pro</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
let authMode = 'login';
let isSearchMode = false;
let pollTimer = null;
let currentAssets = [];

function checkSession() {
    $.getJSON('auth.php', function(data) {
        if (!data.authenticated) {
            $('#dashboardSection, #navUserControls').addClass('d-none');
            $('#authSection').removeClass('d-none');
            if (pollTimer) clearInterval(pollTimer);
            return;
        }

        $('#authSection').addClass('d-none');
        $('#dashboardSection, #navUserControls').removeClass('d-none');
        $('#userEmailLabel').text(data.email);

        if (data.plan_tier === 'PRO') {
            $('#planBadge').removeClass('bg-secondary').addClass('bg-warning text-dark').text('PRO');
            $('#usageMeter').text(data.asset_count + ' Assets (Unlimited)');
            $('#openUpgradeBtn').addClass('d-none');
            $('#searchHint').text('Pro unlocked: Search by text description or upload a query image.');
        } else {
            $('#planBadge').removeClass('bg-warning text-dark').addClass('bg-secondary').text('FREE');
            $('#usageMeter').text(data.asset_count + ' / ' + data.asset_limit + ' Free Assets');
            $('#openUpgradeBtn').removeClass('d-none');
            $('#searchHint').text('Free tier: Text search included. Cross-modal image search requires Pro.');
        }

        if (!isSearchMode) loadAssets();
        if (!pollTimer) {
            pollTimer = setInterval(function() {
                if (!isSearchMode) {
                    loadAssets();
                    refreshUsage();
                }
            }, 4000);
        }
    });
}

function refreshUsage() {
    $.getJSON('auth.php', function(data) {
        if (!data.authenticated) return;
        if (data.plan_tier === 'PRO') {
            $('#usageMeter').text(data.asset_count + ' Assets (Unlimited)');
        } else {
            $('#usageMeter').text(data.asset_count + ' / ' + data.asset_limit + ' Free Assets');
        }
    });
}

function renderAssets(assets) {
    currentAssets = assets;
    const tbody = $('#assetTableBody').empty();

    if (!assets.length) {
        tbody.append('<tr><td colspan="5" class="text-center text-muted py-4">No assets found.</td></tr>');
        return;
    }

    assets.forEach(function(a, idx) {
        let badgeClass = 'bg-secondary';
        if (a.status === 'COMPLETED') badgeClass = 'bg-success';
        if (a.status === 'FAILED') badgeClass = 'bg-danger';

        const simBadge = a.similarity !== undefined
            ? ` <span class="badge bg-info text-dark">${(parseFloat(a.similarity) * 100).toFixed(1)}% match</span>`
            : '';

        const inspectBtn = a.status === 'COMPLETED'
            ? `<button class="btn btn-outline-primary btn-sm inspect-btn" data-idx="${idx}">Inspect</button>`
            : '';

        tbody.append(`
            <tr>
                <td>${$('<div>').text(a.filename).html()}${simBadge}</td>
                <td>${$('<div>').text(a.mime_type).html()}</td>
                <td><span class="badge ${badgeClass}">${a.status}</span></td>
                <td class="small">${$('<div>').text(a.summary || '').html()}</td>
                <td>${inspectBtn}</td>
            </tr>
        `);
    });
}

function loadAssets() {
    $.getJSON('assets.php', function(data) {
        renderAssets(data);
    });
}

$('#authToggleLink').on('click', function(e) {
    e.preventDefault();
    authMode = authMode === 'login' ? 'register' : 'login';
    $('#authTitle').text(authMode === 'login' ? 'Sign In' : 'Create Free Account');
    $('#authSubmitBtn').text(authMode === 'login' ? 'Sign In' : 'Register (Free Tier)');
    $('#authToggleText').text(authMode === 'login' ? 'Need an account?' : 'Already have an account?');
    $('#authToggleLink').text(authMode === 'login' ? 'Create Free Account' : 'Sign In');
    $('#authAlert').addClass('d-none');
});

$('#authForm').on('submit', function(e) {
    e.preventDefault();
    $('#authAlert').addClass('d-none');
    $.post('auth.php', {
        action: authMode,
        email: $('#authEmail').val(),
        password: $('#authPassword').val()
    }, function() {
        checkSession();
    }).fail(function(xhr) {
        const msg = xhr.responseJSON?.error || 'Authentication failed.';
        $('#authAlert').text(msg).removeClass('d-none');
    });
});

$('#logoutBtn').on('click', function() {
    $.post('auth.php', { action: 'logout' }, function() {
        isSearchMode = false;
        $('#showAllBtn').addClass('d-none');
        checkSession();
    });
});

$('#uploadForm').on('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    $('#uploadStatus').removeClass('d-none alert-danger alert-success').addClass('alert-info').text('Uploading...');

    $.ajax({
        url: 'upload.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function() {
            $('#uploadStatus').removeClass('alert-info alert-danger').addClass('alert-success')
                .text('Uploaded! Processing asynchronously...');
            $('#assetFile').val('');
            isSearchMode = false;
            $('#showAllBtn').addClass('d-none');
            loadAssets();
            refreshUsage();
        },
        error: function(xhr) {
            const res = xhr.responseJSON || {};
            $('#uploadStatus').removeClass('alert-info alert-success').addClass('alert-danger')
                .text(res.error || 'Upload failed.');
            if (xhr.status === 402) {
                new bootstrap.Modal(document.getElementById('upgradeModal')).show();
            }
        }
    });
});

$('#searchForm').on('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    $('#uploadStatus').addClass('d-none');

    $.ajax({
        url: 'search.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function(data) {
            isSearchMode = true;
            $('#showAllBtn').removeClass('d-none');
            renderAssets(data);
        },
        error: function(xhr) {
            const res = xhr.responseJSON || {};
            $('#uploadStatus').removeClass('d-none alert-success alert-info').addClass('alert-danger')
                .text(res.error || 'Search failed.');
            if (xhr.status === 402) {
                new bootstrap.Modal(document.getElementById('upgradeModal')).show();
            }
        }
    });
});

$('#showAllBtn').on('click', function() {
    isSearchMode = false;
    $('#searchText').val('');
    $('#searchImage').val('');
    $(this).addClass('d-none');
    loadAssets();
});

$('#upgradeForm').on('submit', function(e) {
    e.preventDefault();
    $('#upgradeAlert').addClass('d-none');
    $.post('upgrade.php', { card_number: $('#cardNumber').val() }, function(res) {
        bootstrap.Modal.getInstance(document.getElementById('upgradeModal')).hide();
        $('#uploadStatus').removeClass('d-none alert-danger alert-info').addClass('alert-success')
            .text('Upgraded to Pro! Receipt ID: ' + res.receipt_id);
        checkSession();
    }).fail(function(xhr) {
        $('#upgradeAlert').text(xhr.responseJSON?.error || 'Upgrade failed.').removeClass('d-none');
    });
});

$(document).on('click', '.inspect-btn', function() {
    const a = currentAssets[$(this).data('idx')];
    $('#inspectTitle').text(a.filename);
    $('#inspectMime').text(a.mime_type);
    $('#inspectSummary').text(a.summary || '');
    const pills = $('#inspectPills').empty();
    const meta = a.extracted_metadata || {};
    (meta.tags || meta.entities || []).forEach(function(tag) {
        pills.append(`<span class="badge bg-primary me-1">${$('<div>').text(tag).html()}</span>`);
    });
    $('#inspectJson').text(JSON.stringify(meta, null, 2));
    new bootstrap.Modal(document.getElementById('inspectModal')).show();
});

$(document).ready(checkSession);
</script>
</body>
</html>