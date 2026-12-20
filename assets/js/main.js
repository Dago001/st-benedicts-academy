// assets/js/main.js

// Site-wide globals (BASE_URL / CSRF_TOKEN are defined by includes/header.php)
function escapeHtml(value) {
    return String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

// Mobile Menu Toggle
document.addEventListener('DOMContentLoaded', function() {
    const mobileToggle = document.getElementById('mobileMenuToggle');
    const navMenu = document.getElementById('navMenu');

    if (mobileToggle && navMenu) {
        mobileToggle.addEventListener('click', function() {
            const isActive = navMenu.classList.toggle('active');
            mobileToggle.setAttribute('aria-expanded', isActive ? 'true' : 'false');
            const icon = mobileToggle.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-bars', !isActive);
                icon.classList.toggle('fa-times', isActive);
            }
        });

        // Close mobile menu when clicking any link inside it
        navMenu.querySelectorAll('a').forEach(function(link) {
            link.addEventListener('click', function() {
                navMenu.classList.remove('active');
                mobileToggle.setAttribute('aria-expanded', 'false');
                const icon = mobileToggle.querySelector('i');
                if (icon) {
                    icon.classList.add('fa-bars');
                    icon.classList.remove('fa-times');
                }
            });
        });
    }

    // Close mobile menu when clicking outside
    document.addEventListener('click', function(event) {
        if (navMenu && navMenu.classList.contains('active') &&
            !navMenu.contains(event.target) &&
            !mobileToggle.contains(event.target)) {
            navMenu.classList.remove('active');
            if (mobileToggle) {
                mobileToggle.setAttribute('aria-expanded', 'false');
                const icon = mobileToggle.querySelector('i');
                if (icon) {
                    icon.classList.add('fa-bars');
                    icon.classList.remove('fa-times');
                }
            }
        }
    });

    // Collapsible Navigation & Sidebar Dropdown Sections (STUDENTS, FEES, ACADEMICS, etc.)
    function initNavSectionDropdowns() {
        // Mobile navigation menu section dropdowns
        document.querySelectorAll('.nav-portal-section-toggle').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const parent = btn.closest('.nav-portal-section');
                if (!parent) return;
                const submenu = parent.querySelector('.nav-portal-submenu');
                const isOpen = parent.classList.toggle('open');
                btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                if (submenu) {
                    submenu.style.display = isOpen ? 'block' : 'none';
                }
            });
        });

        // PC / Tablet sidebar section dropdowns
        document.querySelectorAll('.sidebar-section-toggle').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const parent = btn.closest('.nav-section-dropdown');
                if (!parent) return;
                const submenu = parent.querySelector('.sidebar-submenu');
                const isOpen = parent.classList.toggle('open');
                btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                if (submenu) {
                    submenu.style.display = isOpen ? 'block' : 'none';
                }
            });
        });
    }
    initNavSectionDropdowns();

    // Dashboard sidebar drawer (phones / tablets)
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    const sidebarClose = document.getElementById('sidebarClose');
    function setSidebar(open) {
        document.body.classList.toggle('sidebar-open', open);
        if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function () { setSidebar(!document.body.classList.contains('sidebar-open')); });
        if (sidebarOverlay) sidebarOverlay.addEventListener('click', function () { setSidebar(false); });
        if (sidebarClose) sidebarClose.addEventListener('click', function () { setSidebar(false); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setSidebar(false); });
        window.addEventListener('resize', function () { if (window.innerWidth > 991) setSidebar(false); });
        // Following a link inside the drawer closes it
        document.querySelectorAll('#appSidebar a').forEach(function (a) { a.addEventListener('click', function () { setSidebar(false); }); });
    }

    // Wrap bare tables so wide ones scroll inside their card instead of the page
    document.querySelectorAll('table').forEach(function (t) {
        if (t.closest('.table-responsive, .dataTables_wrapper, .timetable')) return;
        const wrap = document.createElement('div');
        wrap.className = 'table-responsive';
        t.parentNode.insertBefore(wrap, t);
        wrap.appendChild(t);
    });

    // Dropdown in the top navigation: tap to open on touch screens
    document.querySelectorAll('.dropdown-toggle').forEach(function (toggle) {
        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            const li = toggle.closest('.dropdown');
            if (li) { li.classList.toggle('open'); li.classList.toggle('active'); }
        });
    });

    // Dashboard User Profile Dropdown
    function initUserDropdown() {
        let userDropdownWrapper = document.getElementById('userDropdownWrapper');
        const dashboardHeader = document.querySelector('.dashboard-header');

        // Automatic fallback: if header exists on page but dropdown pill is missing, inject it on desktop
        if (!userDropdownWrapper && dashboardHeader && window.CURRENT_USER) {
            const wrap = document.createElement('div');
            wrap.className = 'user-dropdown-wrapper';
            wrap.id = 'userDropdownWrapper';
            const uName = String(window.CURRENT_USER.name || 'User').replace(/[&<>"']/g, function(m) {
                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m];
            });
            const uRole = String(window.CURRENT_USER.badge || window.CURRENT_USER.role || 'Member').replace(/[&<>"']/g, function(m) {
                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m];
            });
            const baseUrl = window.BASE_URL || '';
            wrap.innerHTML = `
                <button type="button" class="user-dropdown-toggle" id="userDropdownToggle" aria-haspopup="true" aria-expanded="false" title="${uName} (${uRole})">
                    <span class="user-avatar-circle">
                        <i class="fas fa-user-circle"></i>
                    </span>
                    <span class="user-meta-info">
                        <span class="user-display-name">${uName}</span>
                        <small class="user-display-role">${uRole}</small>
                    </span>
                    <i class="fas fa-chevron-down user-dropdown-caret"></i>
                </button>
                <div class="user-dropdown-popover" id="userDropdownPopover" role="menu">
                    <div class="user-popover-header">
                        <div class="popover-avatar">
                            <i class="fas fa-user-circle"></i>
                        </div>
                        <div class="popover-details">
                            <span class="popover-name">${uName}</span>
                            <span class="popover-role">${uRole}</span>
                        </div>
                    </div>
                    <div class="user-popover-divider"></div>
                    <a href="${baseUrl}/profile" class="user-popover-link" role="menuitem">
                        <i class="fas fa-user-cog"></i>
                        <span>Profile &amp; Settings</span>
                    </a>
                    <div class="user-popover-divider"></div>
                    <a href="${baseUrl}/logout" class="user-popover-link logout" role="menuitem">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>
                </div>
            `;
            dashboardHeader.appendChild(wrap);
            userDropdownWrapper = wrap;
        }

        const userDropdownToggle = document.getElementById('userDropdownToggle');
        if (userDropdownWrapper && userDropdownToggle && !userDropdownToggle.dataset.dropdownBound) {
            userDropdownToggle.dataset.dropdownBound = '1';
            userDropdownToggle.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const isOpen = userDropdownWrapper.classList.toggle('open');
                userDropdownToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
            document.addEventListener('click', function (e) {
                if (!userDropdownWrapper.contains(e.target)) {
                    userDropdownWrapper.classList.remove('open');
                    userDropdownToggle.setAttribute('aria-expanded', 'false');
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && userDropdownWrapper.classList.contains('open')) {
                    userDropdownWrapper.classList.remove('open');
                    userDropdownToggle.setAttribute('aria-expanded', 'false');
                }
            });
        }
    }
    initUserDropdown();

    // aria-expanded for the main menu toggle
    if (mobileToggle && navMenu) {
        mobileToggle.addEventListener('click', function () {
            mobileToggle.setAttribute('aria-expanded', navMenu.classList.contains('active') ? 'true' : 'false');
        });
    }

    // Initialize tooltips
    const tooltips = document.querySelectorAll('[data-tooltip]');
    tooltips.forEach(element => {
        element.addEventListener('mouseenter', showTooltip);
        element.addEventListener('mouseleave', hideTooltip);
    });

    // Lazy loading images (only swap src when data-src is explicitly present)
    const lazyImages = document.querySelectorAll('img[loading="lazy"][data-src]');
    if ('IntersectionObserver' in window && lazyImages.length > 0) {
        const imageObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const img = entry.target;
                    if (img.dataset.src) {
                        img.src = img.dataset.src;
                    }
                    img.classList.add('loaded');
                    imageObserver.unobserve(img);
                }
            });
        });

        lazyImages.forEach(img => imageObserver.observe(img));
    }

    // Form validation
    const forms = document.querySelectorAll('form[data-validate]');
    forms.forEach(form => {
        form.addEventListener('submit', validateForm);
    });

    // Check for notifications
    checkNotifications();

    // Initialize data tables
    window.addEventListener("load", initializeDataTables);
});

// Tooltip functions
function showTooltip(event) {
    const element = event.target;
    const text = element.dataset.tooltip;

    const tooltip = document.createElement('div');
    tooltip.className = 'tooltip';
    tooltip.textContent = text;
    tooltip.id = 'current-tooltip';

    document.body.appendChild(tooltip);

    const rect = element.getBoundingClientRect();
    tooltip.style.top = rect.top - tooltip.offsetHeight - 5 + 'px';
    tooltip.style.left = rect.left + (rect.width / 2) - (tooltip.offsetWidth / 2) + 'px';
}

function hideTooltip() {
    const tooltip = document.getElementById('current-tooltip');
    if (tooltip) {
        tooltip.remove();
    }
}

// Form validation
function validateForm(event) {
    const form = event.target;
    let isValid = true;

    // Required fields
    const requiredFields = form.querySelectorAll('[required]');
    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            markFieldInvalid(field, 'This field is required');
            isValid = false;
        } else {
            markFieldValid(field);
        }
    });

    // Email validation
    const emailFields = form.querySelectorAll('input[type="email"]');
    emailFields.forEach(field => {
        if (field.value && !isValidEmail(field.value)) {
            markFieldInvalid(field, 'Please enter a valid email address');
            isValid = false;
        }
    });

    // Phone validation (Nigerian)
    const phoneFields = form.querySelectorAll('input[type="tel"]');
    phoneFields.forEach(field => {
        if (field.value && !isValidPhone(field.value)) {
            markFieldInvalid(field, 'Please enter a valid Nigerian phone number');
            isValid = false;
        }
    });

    // Password match
    const password = form.querySelector('input[name="password"]');
    const confirmPassword = form.querySelector('input[name="confirm_password"]');
    if (password && confirmPassword && password.value !== confirmPassword.value) {
        markFieldInvalid(confirmPassword, 'Passwords do not match');
        isValid = false;
    }

    if (!isValid) {
        event.preventDefault();
        showFormError('Please correct the errors in the form');
    }
}

function markFieldInvalid(field, message) {
    field.classList.add('error');

    let errorDiv = field.parentNode.querySelector('.error-message');
    if (!errorDiv) {
        errorDiv = document.createElement('div');
        errorDiv.className = 'error-message';
        field.parentNode.appendChild(errorDiv);
    }
    errorDiv.textContent = message;
}

function markFieldValid(field) {
    field.classList.remove('error');
    const errorDiv = field.parentNode.querySelector('.error-message');
    if (errorDiv) {
        errorDiv.remove();
    }
}

function isValidEmail(email) {
    const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return re.test(email);
}

function isValidPhone(phone) {
    const re = /^0[789][01]\d{8}$/;
    return re.test(phone);
}

function showFormError(message) {
    const alert = document.createElement('div');
    alert.className = 'alert alert-error';
    alert.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + message;

    const form = document.querySelector('form');
    form.insertBefore(alert, form.firstChild);

    setTimeout(() => {
        alert.remove();
    }, 5000);
}

// Notifications
function checkNotifications() {
    if (typeof BASE_URL === 'undefined' || !window.IS_AUTH) return;
    fetch(BASE_URL + '/api/notifications?action=get_count', { credentials: 'same-origin' })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.count > 0) {
                updateNotificationBadge(data.count);
            }
        })
        .catch(error => console.error('Error checking notifications:', error));
}

function updateNotificationBadge(count) {
    const badge = document.querySelector('.notification-badge');
    if (badge) {
        badge.textContent = count;
        badge.style.display = count > 0 ? 'block' : 'none';
    }
}

// DataTables initialization
function initializeDataTables() {
    if (typeof $ === 'undefined' || typeof $.fn.DataTable === 'undefined') return;
    // Report DataTables problems in the console instead of popping an alert at visitors
    $.fn.dataTable.ext.errMode = function (settings, helpPage, message) { console.warn(message); };
    const tables = document.querySelectorAll('.data-table');
    tables.forEach(table => {
        // Pages that configure their own table have already initialised it by now
        if (!$.fn.DataTable.isDataTable(table)) {
            $(table).DataTable({
                pageLength: 10,
                lengthMenu: [[10, 25, 50, -1], [10, 25, 50, "All"]],
                responsive: true,
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search...",
                    lengthMenu: "Show _MENU_ entries",
                    info: "Showing _START_ to _END_ of _TOTAL_ entries",
                    paginate: {
                        first: '<i class="fas fa-angle-double-left"></i>',
                        previous: '<i class="fas fa-angle-left"></i>',
                        next: '<i class="fas fa-angle-right"></i>',
                        last: '<i class="fas fa-angle-double-right"></i>'
                    }
                }
            });
        }
    });
}

// AJAX Form Submission
function submitFormAjax(formId, url, callback) {
    const form = document.getElementById(formId);
    if (!form) return;

    form.addEventListener('submit', function(e) {
        e.preventDefault();

        const formData = new FormData(form);
        const submitButton = form.querySelector('button[type="submit"]');

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        }

        fetch(url, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.innerHTML = 'Submit';
            }

            if (callback) {
                callback(data);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.innerHTML = 'Submit';
            }
            showFormError('An error occurred. Please try again.');
        });
    });
}

// Print function
function printElement(elementId) {
    const element = document.getElementById(elementId);
    if (!element) return;

    const printWindow = window.open('', '_blank');
    printWindow.document.write('<html><head><title>Print</title>');
    printWindow.document.write('<link rel="stylesheet" href="' + BASE_URL + '/assets/css/style.css">');
    printWindow.document.write('</head><body>');
    printWindow.document.write(element.innerHTML);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.print();
}

// Dark/Light mode toggle
function toggleTheme() {
    const body = document.body;
    body.classList.toggle('dark-mode');

    const isDark = body.classList.contains('dark-mode');
    localStorage.setItem('theme', isDark ? 'dark' : 'light');

    const toggleButton = document.querySelector('.theme-toggle i');
    if (toggleButton) {
        toggleButton.className = isDark ? 'fas fa-sun' : 'fas fa-moon';
    }
}

// Universal handler for Bootstrap-style [data-toggle="tab"] buttons without requiring Bootstrap JS
document.addEventListener('click', function(e) {
    const tabLink = e.target.closest('[data-toggle="tab"]');
    if (!tabLink) return;
    const targetSelector = tabLink.getAttribute('href') || tabLink.getAttribute('data-target');
    if (!targetSelector || targetSelector.charAt(0) !== '#') return;
    const targetPane = document.querySelector(targetSelector);
    if (!targetPane) return;

    e.preventDefault();
    const navContainer = tabLink.closest('.nav, .nav-tabs, .nav-pills, ul');
    if (navContainer) {
        navContainer.querySelectorAll('[data-toggle="tab"]').forEach(function(el) {
            el.classList.remove('active');
            el.setAttribute('aria-selected', 'false');
        });
    }
    tabLink.classList.add('active');
    tabLink.setAttribute('aria-selected', 'true');

    const paneContainer = targetPane.parentElement;
    if (paneContainer) {
        paneContainer.querySelectorAll(':scope > .tab-pane').forEach(function(pane) {
            pane.classList.remove('active', 'show');
        });
    }
    targetPane.classList.add('active', 'show');
});

// Ensure consistent brand light theme across all portal pages (prevents late color-inversion FOUC)
if (document.body && document.body.classList.contains('dark-mode')) {
    document.body.classList.remove('dark-mode');
}
try {
    if (localStorage.getItem('theme') === 'dark') {
        localStorage.removeItem('theme');
    }
} catch (e) {}

// Export to Excel
function exportToExcel(tableId, filename) {
    const table = document.getElementById(tableId);
    if (!table) return;

    let csv = [];
    const rows = table.querySelectorAll('tr');

    rows.forEach(row => {
        const rowData = [];
        const cols = row.querySelectorAll('td, th');

        cols.forEach(col => {
            let text = col.innerText.replace(/,/g, '');
            rowData.push(text);
        });

        csv.push(rowData.join(','));
    });

    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename || 'export.csv';
    a.click();
    window.URL.revokeObjectURL(url);
}

// ---- Global Enterprise Table "Actions ▾" Dropdown (Uniform across all 7 roles) ----
(function () {
    function inferActionLabel(el) {
        const direct = (el.getAttribute('title') || el.getAttribute('aria-label') || el.dataset?.tooltip || '').trim();
        if (direct) return direct;
        const txt = (el.textContent || '').replace(/\s+/g, ' ').trim();
        if (txt) return txt;
        const icon = el.querySelector('i');
        const cls = icon ? icon.className : '';
        if (cls.includes('fa-edit') || cls.includes('fa-pen')) return 'Edit';
        if (cls.includes('fa-eye')) return 'View Details';
        if (cls.includes('fa-trash')) return 'Delete';
        if (cls.includes('fa-ban')) return 'Deactivate';
        if (cls.includes('fa-check')) return 'Approve';
        if (cls.includes('fa-key')) return 'Reset Password';
        if (cls.includes('fa-book')) return 'Assign Subjects';
        if (cls.includes('fa-print')) return 'Print';
        if (cls.includes('fa-download')) return 'Download';
        if (cls.includes('fa-envelope')) return 'Message';
        if (cls.includes('fa-money') || cls.includes('fa-credit-card')) return 'Payments';
        return 'Action';
    }

    function isDangerAction(el, label) {
        const cls = (el.className || '') + ' ' + ((el.querySelector('i')?.className) || '');
        const low = (label || '').toLowerCase();
        return cls.includes('danger') || cls.includes('delete') || cls.includes('fa-trash') || cls.includes('fa-ban')
            || low.includes('delete') || low.includes('deactivate') || low.includes('remove') || low.includes('reject');
    }

    let activePortalMenu = null;
    let activePortalOrigin = null;
    let activePortalWrap = null;

    function closeAllActionMenus(exceptWrap) {
        if (activePortalMenu && activePortalWrap !== exceptWrap) {
            activePortalMenu.style.display = '';
            activePortalMenu.style.left = '';
            activePortalMenu.style.top = '';
            activePortalMenu.classList.remove('is-floating-open');
            if (activePortalOrigin && activePortalMenu.parentNode !== activePortalOrigin) {
                activePortalOrigin.appendChild(activePortalMenu);
            }
            if (activePortalWrap) {
                activePortalWrap.classList.remove('open');
                const b = activePortalWrap.querySelector('.erp-action-trigger');
                if (b) b.setAttribute('aria-expanded', 'false');
            }
            activePortalMenu = null;
            activePortalOrigin = null;
            activePortalWrap = null;
        }
        document.querySelectorAll('.erp-action-dropdown.open').forEach(function (dd) {
            if (dd !== exceptWrap) {
                dd.classList.remove('open');
                const btn = dd.querySelector('.erp-action-trigger');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    function enhanceActionCell(td) {
        if (!td || td.dataset.erpActionsEnhanced === '1') return;
        let container = td;
        const innerWrap = td.querySelector(':scope > .action-buttons, :scope > .actions, :scope > .btn-group, :scope > div');
        if (innerWrap && td.children.length === 1) {
            container = innerWrap;
        }
        const children = Array.from(container.children).filter(function (ch) {
            return ch.matches('a, button, form, span.btn-icon');
        });
        if (children.length < 2) return;

        td.dataset.erpActionsEnhanced = '1';
        const wrap = document.createElement('div');
        wrap.className = 'erp-action-dropdown';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'erp-action-trigger';
        trigger.setAttribute('aria-haspopup', 'true');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.innerHTML = '<span>Actions</span> <i class="fas fa-chevron-down" style="font-size:0.65rem;"></i>';

        const menu = document.createElement('div');
        menu.className = 'erp-action-menu';
        menu.setAttribute('role', 'menu');

        children.forEach(function (ch) {
            const targetBtn = ch.tagName === 'FORM' ? (ch.querySelector('button[type="submit"], button') || ch) : ch;
            const label = inferActionLabel(targetBtn);
            const hasVisibleText = (targetBtn.textContent || '').replace(/\s+/g, ' ').trim().length > 0;
            if (!hasVisibleText) {
                const span = document.createElement('span');
                span.textContent = label;
                targetBtn.appendChild(span);
            }
            if (targetBtn.tagName === 'SPAN') {
                targetBtn.classList.add('erp-act-disabled');
            } else if (isDangerAction(targetBtn, label)) {
                targetBtn.classList.add('erp-act-danger');
            }
            targetBtn.setAttribute('role', 'menuitem');
            menu.appendChild(ch);
        });

        wrap.appendChild(trigger);
        wrap.appendChild(menu);
        td.innerHTML = '';
        td.appendChild(wrap);
    }

    function initPortalActionDropdowns(root) {
        if (!document.body || !document.body.classList.contains('in-portal')) return;
        const scope = root || document;
        scope.querySelectorAll('table.data-table, table.table').forEach(function (tbl) {
            const headers = Array.from(tbl.querySelectorAll('thead th'));
            let actionColIdx = -1;
            headers.forEach(function (th, idx) {
                const t = (th.textContent || '').trim().toLowerCase();
                if (t === 'actions' || t === 'action') actionColIdx = idx;
            });
            tbl.querySelectorAll('tbody tr').forEach(function (tr) {
                const explicit = tr.querySelector('td.actions, td.action-buttons');
                if (explicit) {
                    enhanceActionCell(explicit);
                } else if (actionColIdx >= 0 && tr.children[actionColIdx]) {
                    enhanceActionCell(tr.children[actionColIdx]);
                }
            });
        });
    }

    // Bulletproof delegated click handler (survives DataTables redraws & never clips inside overflow containers)
    document.addEventListener('click', function (e) {
        const trigger = e.target.closest('.erp-action-trigger');
        if (trigger) {
            e.preventDefault();
            e.stopPropagation();
            const wrap = trigger.closest('.erp-action-dropdown');
            if (!wrap) return;

            const isAlreadyOpen = (activePortalWrap === wrap);
            closeAllActionMenus(null);
            if (isAlreadyOpen) return;

            const menu = wrap.querySelector('.erp-action-menu');
            if (!menu) return;

            wrap.classList.add('open');
            trigger.setAttribute('aria-expanded', 'true');

            // Mount menu directly to document.body while open so parent overflow:hidden never clips it
            document.body.appendChild(menu);
            menu.classList.add('is-floating-open');
            menu.style.display = 'flex';
            menu.style.visibility = 'hidden';

            const rect = trigger.getBoundingClientRect();
            const menuWidth = Math.max(menu.offsetWidth || 185, 185);
            const menuHeight = menu.offsetHeight || 160;
            let left = rect.right - menuWidth;
            if (left < 10) left = 10;
            let top = rect.bottom + 6;
            if (top + menuHeight > window.innerHeight - 10) {
                top = Math.max(10, rect.top - menuHeight - 6);
            }
            menu.style.left = left + 'px';
            menu.style.top = top + 'px';
            menu.style.visibility = 'visible';

            activePortalMenu = menu;
            activePortalOrigin = wrap;
            activePortalWrap = wrap;
            return;
        }

        if (activePortalMenu && activePortalMenu.contains(e.target)) {
            // Allow clicks on menu links/buttons to execute, then close menu
            if (e.target.closest('a, button')) {
                setTimeout(function () { closeAllActionMenus(null); }, 0);
            }
            return;
        }

        closeAllActionMenus(null);
    });

    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAllActionMenus(null); });
    window.addEventListener('scroll', function () { closeAllActionMenus(null); }, true);
    window.addEventListener('resize', function () { closeAllActionMenus(null); });

    document.addEventListener('DOMContentLoaded', function () {
        initPortalActionDropdowns(document);
        if (window.jQuery) {
            window.jQuery(document).on('draw.dt', function (e, settings) {
                if (settings && settings.nTable) {
                    initPortalActionDropdowns(settings.nTable);
                }
            });
        }
    });
    window.addEventListener('load', function () { initPortalActionDropdowns(document); });
})();