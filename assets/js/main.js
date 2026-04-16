/**
 * assets/js/main.js
 *
 * FIX summary:
 *  - All admin actions now POST to api.php with an `action` field
 *  - Admin login uses the real API instead of a hard-coded password check
 *  - createClient() properly saves to DB via api.php?action=create_client
 *  - adminUpload() reads the selected client from the dropdown
 *  - loadAdminClients() fetches real data and populates both the list and upload select
 *  - openLightbox() now reads the <img> src from the clicked element
 *  - handleClientLogin() calls api.php?action=client_login then loads real images
 */

document.addEventListener('DOMContentLoaded', function () {
    console.log('DOM loaded');

    // ── Scroll reveal ───────────────────────────────────────────────────
    const revealObserver = new IntersectionObserver((entries, obs) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('active');
                obs.unobserve(entry.target);
            }
        });
    }, { threshold: 0.15 });

    document.querySelectorAll('.reveal').forEach(el => revealObserver.observe(el));

    // ── Sticky nav ──────────────────────────────────────────────────────
    const nav = document.getElementById('navbar');
    if (nav) {
        window.addEventListener('scroll', () => {
            nav.classList.toggle('scrolled', window.scrollY > 50);
        });
    }

    // ── Public portfolio gallery ────────────────────────────────────────
    loadGallery();

    // ── Upload form (admin panel) ───────────────────────────────────────
    const uploadForm = document.getElementById('uploadForm') || document.getElementById('admin-upload-form');
    if (uploadForm) {
        uploadForm.addEventListener('submit', adminUpload);
    }
});

// ── LIGHTBOX ──────────────────────────────────────────────────────────────
// FIX: Accept both an element and a raw src string so both callers work
function openLightbox(elOrSrc) {
    let src;
    if (typeof elOrSrc === 'string') {
        src = elOrSrc;
    } else {
        // Called with the gallery-item div element
        const img = elOrSrc.querySelector('img');
        src = img ? img.src : '';
    }
    document.getElementById('lightbox-img').src = src;
    document.getElementById('lightbox').classList.add('active');
}

function closeLightbox() {
    document.getElementById('lightbox').classList.remove('active');
    document.getElementById('lightbox-img').src = '';
}

// Close lightbox on backdrop click
document.addEventListener('click', function (e) {
    const lb = document.getElementById('lightbox');
    if (lb && e.target === lb) closeLightbox();
});

// ── PUBLIC GALLERY ────────────────────────────────────────────────────────
async function loadGallery() {
    const container = document.getElementById('portfolio-gallery');
    if (!container) return;

    try {
        const res    = await fetch('get_images.php');
        const images = await res.json();

        container.innerHTML = '';

        if (!Array.isArray(images) || images.length === 0) {
            container.innerHTML =
                '<div style="text-align:center;grid-column:1/-1;color:#999;padding:50px;">' +
                'No images yet. Upload from the admin panel.</div>';
            return;
        }

        images.slice(0, 6).forEach(src => {
            const div = document.createElement('div');
            div.className = 'gallery-item reveal';
            div.onclick   = () => openLightbox(src);
            div.innerHTML =
                `<img src="${src}" loading="lazy">` +
                `<div class="gallery-overlay"><i class="fas fa-search"></i></div>`;
            container.appendChild(div);

            // Trigger reveal observer for dynamically added elements
            const obs = new IntersectionObserver((entries, o) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('active');
                        o.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.1 });
            obs.observe(div);
        });

    } catch (err) {
        console.error('Gallery load error:', err);
    }
}

// ── ADMIN LOGIN ───────────────────────────────────────────────────────────
// FIX: Now calls api.php instead of comparing a hard-coded password
async function adminLogin(e) {
    e.preventDefault();
    const username = document.getElementById('admin-user').value;
    const password = document.getElementById('admin-pass').value;

    try {
        const fd = new FormData();
        fd.append('action',   'admin_login');
        fd.append('username', username);
        fd.append('password', password);

        const res  = await fetch('api.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (data.status === 'success') {
            document.getElementById('admin-login-form').style.display = 'none';
            document.getElementById('admin-content').style.display    = 'block';
            loadAdminClients();
        } else {
            alert('Login failed: ' + (data.message || 'Invalid credentials.'));
        }
    } catch (err) {
        console.error(err);
        alert('Network error during login.');
    }
}

// ── CREATE CLIENT ─────────────────────────────────────────────────────────
// FIX: POSTs to api.php and updates the UI with the real access code from DB
async function createClient(e) {
    e.preventDefault();
    const nameInput = document.getElementById('new-client-name');
    const clientName = nameInput.value.trim();
    if (!clientName) return;

    try {
        const fd = new FormData();
        fd.append('action',      'create_client');
        fd.append('client_name', clientName);

        const res  = await fetch('api.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (data.status === 'success') {
            alert(`✅ Client Created!\n\nName: ${clientName}\nAccess Code: ${data.code}`);
            nameInput.value = '';
            loadAdminClients(); // Refresh list + upload dropdown
        } else {
            alert('Error: ' + (data.message || 'Could not create client.'));
        }
    } catch (err) {
        console.error(err);
        alert('Network error. Check console.');
    }
}

// ── LOAD ADMIN CLIENT LIST ────────────────────────────────────────────────
// FIX: Fetches real data from DB and populates both the table and the upload dropdown
async function loadAdminClients() {
    try {
        const fd = new FormData();
        fd.append('action', 'get_clients');

        const res     = await fetch('api.php', { method: 'POST', body: fd });
        const clients = await res.json();

        // Populate list
        const list = document.getElementById('client-list-ul');
        if (list) {
            if (Array.isArray(clients) && clients.length > 0) {
                list.innerHTML = clients.map(c =>
                    `<li style="padding:8px 0; border-bottom:1px solid #222;">
                        <strong style="color:#c5a059;">${escHtml(c.client_name)}</strong>
                        &nbsp;–&nbsp; Code: <code style="background:#111;padding:2px 6px;">${escHtml(c.access_code)}</code>
                        &nbsp;
                        <button onclick="deleteClient(${c.id})"
                                style="background:#c0392b;color:#fff;border:none;padding:2px 8px;cursor:pointer;font-size:0.75rem;">
                            Delete
                        </button>
                     </li>`
                ).join('');
            } else {
                list.innerHTML = '<li style="color:#999;">No clients yet. Create one above.</li>';
            }
        }

        // Populate upload dropdown
        const select = document.getElementById('upload-client-select');
        if (select) {
            select.innerHTML = '<option value="">-- Select Client --</option>';
            if (Array.isArray(clients)) {
                clients.forEach(c => {
                    const opt = document.createElement('option');
                    opt.value       = c.id;
                    opt.textContent = `${c.client_name} (${c.access_code})`;
                    select.appendChild(opt);
                });
            }
        }

    } catch (err) {
        console.error('loadAdminClients error:', err);
    }
}

// ── DELETE CLIENT ─────────────────────────────────────────────────────────
async function deleteClient(clientId) {
    if (!confirm('Delete this client and ALL their images? This cannot be undone.')) return;

    const fd = new FormData();
    fd.append('action',    'delete_client');
    fd.append('client_id', clientId);

    const res  = await fetch('api.php', { method: 'POST', body: fd });
    const data = await res.json();

    if (data.status === 'success') {
        loadAdminClients();
    } else {
        alert('Error: ' + (data.message || 'Could not delete client.'));
    }
}

// ── ADMIN UPLOAD ──────────────────────────────────────────────────────────
// FIX: Sends client_id + file to api.php?action=upload_image
async function adminUpload(e) {
    e.preventDefault();

    const fileInput    = document.getElementById('uploadFile');
    const clientSelect = document.getElementById('upload-client-select');
    const uploadBtn    = document.getElementById('uploadBtn');
    const uploadMsg    = document.getElementById('uploadMessage');

    const clientId = clientSelect ? clientSelect.value : '';
    if (!clientId) {
        alert('Please select a client before uploading.');
        return;
    }
    if (!fileInput || !fileInput.files.length) {
        alert('Please choose an image file.');
        return;
    }

    if (uploadBtn) { uploadBtn.disabled = true; uploadBtn.textContent = 'Uploading…'; }
    if (uploadMsg) { uploadMsg.style.display = 'block'; uploadMsg.style.color = '#c5a059'; uploadMsg.textContent = 'Uploading…'; }

    try {
        const fd = new FormData();
        fd.append('action',    'upload_image');
        fd.append('client_id', clientId);
        fd.append('image',     fileInput.files[0]);

        const res  = await fetch('api.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (data.status === 'success') {
            if (uploadMsg) { uploadMsg.style.color = '#4CAF50'; uploadMsg.textContent = '✓ Upload successful!'; }
            fileInput.value = '';
            loadGallery(); // Refresh public gallery
            setTimeout(() => { if (uploadMsg) uploadMsg.style.display = 'none'; }, 3000);
        } else {
            if (uploadMsg) { uploadMsg.style.color = '#f44336'; uploadMsg.textContent = '✗ ' + (data.message || 'Upload failed.'); }
        }
    } catch (err) {
        console.error(err);
        if (uploadMsg) { uploadMsg.style.color = '#f44336'; uploadMsg.textContent = '✗ Network error.'; }
    } finally {
        if (uploadBtn) { uploadBtn.disabled = false; uploadBtn.textContent = 'UPLOAD IMAGE'; }
    }
}

// ── CLIENT LOGIN ──────────────────────────────────────────────────────────
// FIX: Validates code against the DB via api.php
async function handleClientLogin(e) {
    e.preventDefault();
    const codeInput = document.getElementById('client-code');
    const code      = codeInput ? codeInput.value.trim() : '';
    if (!code) return;

    try {
        const fd = new FormData();
        fd.append('action',      'client_login');
        fd.append('access_code', code);

        const res  = await fetch('api.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (data.status === 'success') {
            document.querySelector('.client-portal').style.display = 'none';
            document.getElementById('client-gallery-view').style.display = 'block';
            document.getElementById('client-name-display').textContent =
                data.client_name + "'s Gallery";
            loadClientImages(data.client_id);
        } else {
            alert('Access denied: ' + (data.message || 'Invalid code.'));
        }
    } catch (err) {
        console.error(err);
        alert('Network error. Please try again.');
    }
}

// ── CLIENT IMAGES ─────────────────────────────────────────────────────────
async function loadClientImages(clientId) {
    const container = document.getElementById('client-images-container');
    if (!container) return;

    container.innerHTML = '<p style="color:#999;text-align:center;padding:40px;">Loading your gallery…</p>';

    try {
        const res    = await fetch(`get_images.php?client_id=${clientId}`);
        const images = await res.json();

        container.innerHTML = '';

        if (!Array.isArray(images) || images.length === 0) {
            container.innerHTML = '<p style="color:#999;text-align:center;grid-column:1/-1;padding:40px;">No images in your gallery yet.</p>';
            return;
        }

        images.forEach(src => {
            const div = document.createElement('div');
            div.className = 'gallery-item';
            div.onclick   = () => openLightbox(src);
            div.innerHTML =
                `<img src="${src}" loading="lazy">` +
                `<div class="gallery-overlay"><i class="fas fa-search"></i></div>`;
            container.appendChild(div);
        });

    } catch (err) {
        console.error(err);
        container.innerHTML = '<p style="color:#f44336;text-align:center;grid-column:1/-1;">Error loading images.</p>';
    }
}

// ── CONTACT FORM ──────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('contactForm');
    if (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const status = document.getElementById('contactStatus');
            if (status) { status.style.display = 'block'; status.textContent = 'Sending…'; }

            try {
                const res = await fetch('send_email.php', {
                    method:  'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        name:    document.getElementById('contactName').value,
                        email:   document.getElementById('contactEmail').value,
                        message: document.getElementById('contactMessage').value,
                    }),
                });
                const data = await res.json();

                if (status) {
                    status.textContent = data.message;
                    status.style.color = data.status === 'success' ? '#4CAF50' : '#f44336';
                }
                if (data.status === 'success') form.reset();
            } catch (err) {
                if (status) { status.textContent = 'Error sending message.'; status.style.color = '#f44336'; }
            }
            setTimeout(() => { if (status) status.style.display = 'none'; }, 4000);
        });
    }
});

// ── Utilities ─────────────────────────────────────────────────────────────
function escHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

// Make functions accessible from inline HTML attributes
window.openLightbox      = openLightbox;
window.closeLightbox     = closeLightbox;
window.handleClientLogin = handleClientLogin;
window.adminLogin        = adminLogin;
window.createClient      = createClient;
window.adminUpload       = adminUpload;
window.deleteClient      = deleteClient;
