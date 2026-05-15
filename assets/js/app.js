(function () {
    const root = document.documentElement;
    const themeButtons = Array.from(document.querySelectorAll('[data-theme-toggle]'));
    if (window.MunchoTheme && typeof window.MunchoTheme.bind === 'function') {
        window.MunchoTheme.bind(themeButtons);
    } else {
        const savedTheme = localStorage.getItem('muncho-theme') || 'light';
        localStorage.removeItem('muncho-style');
        root.removeAttribute('data-style');

        function applyTheme(theme) {
            root.dataset.theme = theme;
            themeButtons.forEach(function (button) {
                button.textContent = theme === 'dark' ? 'Dark' : 'Light';
            });
        }

        applyTheme(savedTheme);

        if (themeButtons.length) {
            themeButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
                    localStorage.setItem('muncho-theme', next);
                    applyTheme(next);
                });
            });
        }
    }

    const siteHeader = document.querySelector('.site-header');
    if (siteHeader) {
        const syncHeaderState = function () {
            siteHeader.classList.toggle('is-scrolled', window.scrollY > 8);
        };

        syncHeaderState();
        window.addEventListener('scroll', syncHeaderState, { passive: true });
    }

    const navToggle = document.querySelector('[data-nav-toggle]');
    const navMenu = document.querySelector('[data-nav-menu]');
    if (navToggle && navMenu) {
        navToggle.addEventListener('click', function () {
            navMenu.classList.toggle('open');
            navToggle.classList.toggle('open');
        });

        document.addEventListener('click', function (event) {
            if (!navMenu.classList.contains('open')) {
                return;
            }

            if (!navMenu.contains(event.target) && !navToggle.contains(event.target)) {
                navMenu.classList.remove('open');
                navToggle.classList.remove('open');
            }
        });
    }

    const dropdownDetails = Array.from(document.querySelectorAll('details.nav-dropdown, details.admin-profile'));
    if (dropdownDetails.length) {
        dropdownDetails.forEach(function (details) {
            details.addEventListener('toggle', function () {
                if (!details.open) {
                    return;
                }

                dropdownDetails.forEach(function (otherDetails) {
                    if (otherDetails !== details) {
                        otherDetails.open = false;
                    }
                });
            });
        });

        document.addEventListener('click', function (event) {
            dropdownDetails.forEach(function (details) {
                if (details.open && !details.contains(event.target)) {
                    details.open = false;
                }
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') {
                return;
            }

            dropdownDetails.forEach(function (details) {
                details.open = false;
            });
        });
    }

    document.querySelectorAll('[data-confirm]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (!confirm(button.dataset.confirm || 'Are you sure?')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-copy-code]').forEach(function (button) {
        const originalLabel = button.textContent;
        button.addEventListener('click', function () {
            const code = button.dataset.copyCode || '';

            function markCopied() {
                button.textContent = 'Copied';
                button.classList.add('is-copied');
                setTimeout(function () {
                    button.textContent = originalLabel;
                    button.classList.remove('is-copied');
                }, 1600);
            }

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(code).then(markCopied).catch(function () {
                    markCopied();
                });
            } else {
                const temp = document.createElement('input');
                temp.value = code;
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                temp.remove();
                markCopied();
            }
        });
    });

    document.querySelectorAll('[data-quantity]').forEach(function (control) {
        const input = control.querySelector('input[type="number"]');
        const minus = control.querySelector('[data-qty-minus]');
        const plus = control.querySelector('[data-qty-plus]');

        if (!input) {
            return;
        }

        if (minus) {
            minus.addEventListener('click', function () {
                input.value = Math.max(parseInt(input.min || '1', 10), parseInt(input.value || '1', 10) - 1);
            });
        }

        if (plus) {
            plus.addEventListener('click', function () {
                input.value = Math.min(parseInt(input.max || '99', 10), parseInt(input.value || '1', 10) + 1);
            });
        }
    });

    document.querySelectorAll('[data-map-picker]').forEach(function (map) {
        map.addEventListener('click', function (event) {
            const rect = map.getBoundingClientRect();
            const x = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
            const y = Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height));
            const lat = (31.4200 + (1 - y) * 0.24).toFixed(7);
            const lng = (74.2000 + x * 0.34).toFixed(7);
            const form = map.closest('form') || document;
            const latInput = form.querySelector('input[name="latitude"], input[name="new_latitude"], input[name="current_lat"]');
            const lngInput = form.querySelector('input[name="longitude"], input[name="new_longitude"], input[name="current_long"]');
            const pin = map.querySelector('.map-pin');
            if (latInput) latInput.value = lat;
            if (lngInput) lngInput.value = lng;
            if (pin) {
                pin.style.left = (x * 100) + '%';
                pin.style.top = (y * 100) + '%';
            }
        });
    });

    const toast = document.querySelector('[data-toast]');
    if (toast) {
        setTimeout(function () {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(-10px)';
            setTimeout(function () {
                toast.remove();
            }, 220);
        }, 4200);
    }

    function munchoBaseUrl() {
        const base = document.body ? document.body.dataset.baseUrl || '' : '';
        return base.endsWith('/') ? base : base + '/';
    }

    function refreshCartBadge() {
        const badges = document.querySelectorAll('[data-cart-count], .cart-count');
        if (!badges.length) {
            return;
        }

        fetch(munchoBaseUrl() + 'api/cart_count.php', {
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data || !data.success) {
                    return;
                }

                const count = parseInt(data.count || 0, 10);
                badges.forEach(function (badge) {
                    badge.textContent = String(count);
                });

                document.querySelectorAll('.cart-link').forEach(function (link) {
                    link.setAttribute('aria-label', 'Cart with ' + count + ' items');
                });
            })
            .catch(function () {});
    }

    window.addEventListener('pageshow', refreshCartBadge);
    window.addEventListener('focus', refreshCartBadge);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshCartBadge();
        }
    });

    document.querySelectorAll('img').forEach(function (image) {
        if (image.complete) {
            image.classList.add('is-loaded');
            return;
        }

        image.addEventListener('load', function () {
            image.classList.add('is-loaded');
        }, { once: true });
        image.addEventListener('error', function () {
            image.classList.add('is-loaded');
        }, { once: true });
    });

    document.querySelectorAll('.btn, .nav-cta, .login-link, .cart-link, .theme-toggle, .admin-icon-button, .admin-pagination button').forEach(function (target) {
        target.addEventListener('click', function (event) {
            if (target.disabled || target.classList.contains('disabled')) {
                return;
            }

            const rect = target.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const ripple = document.createElement('span');
            ripple.className = 'muncho-ripple';
            ripple.style.width = size + 'px';
            ripple.style.height = size + 'px';
            ripple.style.left = (event.clientX - rect.left - size / 2) + 'px';
            ripple.style.top = (event.clientY - rect.top - size / 2) + 'px';
            target.appendChild(ripple);
            ripple.addEventListener('animationend', function () {
                ripple.remove();
            }, { once: true });
        });
    });

    const revealItems = document.querySelectorAll('.section, .card, .offer-card, .filter-bar, .menu-heading, .experience-band, .auth-card, .table-wrap, .admin-page-header, .admin-stat-card, .admin-chart-card, .footer-newsletter, .payment-card');
    revealItems.forEach(function (item, index) {
        item.classList.add('reveal-item');
        item.style.transitionDelay = Math.min(index % 6, 5) * 45 + 'ms';
    });

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12 });

        revealItems.forEach(function (item) {
            observer.observe(item);
        });
    } else {
        revealItems.forEach(function (item) {
            item.classList.add('is-visible');
        });
    }

    document.querySelectorAll('.stat-card strong').forEach(function (stat) {
        const original = stat.textContent.trim();
        const number = parseInt(original.replace(/[^0-9]/g, ''), 10);
        if (!number || original.indexOf('Rs') !== -1) {
            return;
        }

        let current = 0;
        const suffix = original.replace(/[0-9]/g, '');
        const step = Math.max(1, Math.ceil(number / 24));
        const timer = setInterval(function () {
            current = Math.min(number, current + step);
            stat.textContent = current + suffix;
            if (current >= number) {
                clearInterval(timer);
            }
        }, 32);
    });

    const tracker = document.querySelector('[data-order-tracker]');
    if (tracker) {
        const orderId = tracker.dataset.orderId;
        const badge = tracker.querySelector('[data-track-badge]');
        const title = tracker.querySelector('[data-track-title]');
        const meta = tracker.querySelector('[data-track-meta]');
        const progress = tracker.querySelector('[data-track-progress]');
        const steps = Array.from(tracker.querySelectorAll('[data-track-steps] span'));

        function refreshTracking() {
            fetch('api/order_status.php?order_id=' + encodeURIComponent(orderId), {
                headers: { 'Accept': 'application/json' }
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (!data.success) {
                        return;
                    }

                    const status = data.order.order_status;
                    if (badge) {
                        badge.textContent = status;
                        badge.className = 'badge badge-' + status.toLowerCase().replace(/\s+/g, '-');
                    }
                    if (title) {
                        title.textContent = status;
                    }
                    if (meta) {
                        meta.textContent = 'Last updated: ' + data.order.updated_at;
                    }
                    if (progress) {
                        progress.style.width = data.tracking.progress_percent + '%';
                    }

                    steps.forEach(function (step) {
                        const active = data.tracking.steps.indexOf(step.textContent.trim()) <= data.tracking.steps.indexOf(status);
                        step.classList.toggle('active', active && status !== 'Rejected');
                    });
                })
                .catch(function () {});
        }

        refreshTracking();
        setInterval(refreshTracking, 8000);
    }

    const adminMenuButton = document.querySelector('[data-admin-menu]');
    const adminSidebar = document.querySelector('[data-admin-sidebar]');
    if (adminMenuButton && adminSidebar) {
        adminMenuButton.addEventListener('click', function () {
            document.body.classList.toggle('admin-sidebar-open');
        });

        adminSidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                document.body.classList.remove('admin-sidebar-open');
            });
        });
    }

    function parseChartData(canvas) {
        let labels = [];
        let values = [];
        try {
            labels = JSON.parse(canvas.dataset.labels || '[]');
            values = JSON.parse(canvas.dataset.values || '[]').map(function (value) {
                return Number(value) || 0;
            });
        } catch (error) {
            labels = [];
            values = [];
        }
        return { labels: labels, values: values };
    }

    function chartColors() {
        const styles = getComputedStyle(document.documentElement);
        return {
            primary: styles.getPropertyValue('--primary').trim() || '#ef3f2d',
            accent: styles.getPropertyValue('--accent').trim() || '#ff8a1d',
            gold: styles.getPropertyValue('--gold').trim() || '#ffc247',
            text: styles.getPropertyValue('--text').trim() || '#24160f',
            muted: styles.getPropertyValue('--muted').trim() || '#7c6658',
            line: styles.getPropertyValue('--line').trim() || '#f0ded1',
            surface2: styles.getPropertyValue('--surface-2').trim() || '#fff1e7'
        };
    }

    function prepareCanvas(canvas) {
        const dpr = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        const width = Math.max(320, Math.floor(rect.width || canvas.parentElement.clientWidth || 420));
        const height = Math.max(240, Math.floor(rect.height || 260));
        canvas.width = width * dpr;
        canvas.height = height * dpr;
        canvas.style.height = height + 'px';
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        return { ctx: ctx, width: width, height: height };
    }

    function drawNoData(ctx, width, height, colors) {
        ctx.fillStyle = colors.muted;
        ctx.font = '700 14px Segoe UI, Arial';
        ctx.textAlign = 'center';
        ctx.fillText('No chart data yet', width / 2, height / 2);
    }

    function drawAdminChart(canvas) {
        const type = canvas.dataset.adminChart;
        const data = parseChartData(canvas);
        const colors = chartColors();
        const prepared = prepareCanvas(canvas);
        const ctx = prepared.ctx;
        const width = prepared.width;
        const height = prepared.height;
        const values = data.values;
        const labels = data.labels;
        const maxValue = Math.max(1, ...values);

        ctx.clearRect(0, 0, width, height);
        if (!values.length) {
            drawNoData(ctx, width, height, colors);
            return;
        }

        ctx.font = '700 12px Segoe UI, Arial';
        ctx.lineWidth = 2;

        if (type === 'donut') {
            const total = values.reduce(function (sum, value) { return sum + value; }, 0) || 1;
            const palette = [colors.primary, colors.accent, colors.gold, '#22c55e', '#3b82f6', '#a855f7'];
            let start = -Math.PI / 2;
            const cx = width / 2;
            const cy = height / 2 - 8;
            const radius = Math.min(width, height) * 0.28;
            values.forEach(function (value, index) {
                const slice = (value / total) * Math.PI * 2;
                ctx.beginPath();
                ctx.strokeStyle = palette[index % palette.length];
                ctx.lineWidth = 26;
                ctx.arc(cx, cy, radius, start, start + slice);
                ctx.stroke();
                start += slice;
            });
            ctx.fillStyle = colors.text;
            ctx.font = '800 22px Segoe UI, Arial';
            ctx.textAlign = 'center';
            ctx.fillText(String(Math.round(total)), cx, cy + 7);
            ctx.fillStyle = colors.muted;
            ctx.font = '700 12px Segoe UI, Arial';
            labels.slice(0, 4).forEach(function (label, index) {
                ctx.fillStyle = palette[index % palette.length];
                ctx.fillRect(22, height - 70 + index * 18, 9, 9);
                ctx.fillStyle = colors.muted;
                ctx.textAlign = 'left';
                ctx.fillText(String(label).slice(0, 24), 38, height - 61 + index * 18);
            });
            return;
        }

        if (type === 'horizontal') {
            const left = 120;
            const top = 18;
            const barHeight = 20;
            const gap = 16;
            values.forEach(function (value, index) {
                const y = top + index * (barHeight + gap);
                const available = width - left - 28;
                const barWidth = Math.max(8, (value / maxValue) * available);
                ctx.fillStyle = colors.muted;
                ctx.textAlign = 'right';
                ctx.fillText(String(labels[index] || '').slice(0, 17), left - 12, y + 15);
                ctx.fillStyle = colors.surface2;
                ctx.fillRect(left, y, available, barHeight);
                const gradient = ctx.createLinearGradient(left, 0, left + available, 0);
                gradient.addColorStop(0, colors.primary);
                gradient.addColorStop(1, colors.accent);
                ctx.fillStyle = gradient;
                ctx.fillRect(left, y, barWidth, barHeight);
            });
            return;
        }

        const padding = { left: 38, right: 18, top: 18, bottom: 42 };
        const chartWidth = width - padding.left - padding.right;
        const chartHeight = height - padding.top - padding.bottom;
        ctx.strokeStyle = colors.line;
        ctx.lineWidth = 1;
        for (let i = 0; i <= 3; i += 1) {
            const y = padding.top + (chartHeight / 3) * i;
            ctx.beginPath();
            ctx.moveTo(padding.left, y);
            ctx.lineTo(width - padding.right, y);
            ctx.stroke();
        }

        if (type === 'line') {
            const points = values.map(function (value, index) {
                return {
                    x: padding.left + (chartWidth / Math.max(1, values.length - 1)) * index,
                    y: padding.top + chartHeight - (value / maxValue) * chartHeight
                };
            });
            const gradient = ctx.createLinearGradient(0, padding.top, 0, height - padding.bottom);
            gradient.addColorStop(0, 'rgba(239, 63, 45, 0.22)');
            gradient.addColorStop(1, 'rgba(255, 138, 29, 0.02)');
            ctx.beginPath();
            points.forEach(function (point, index) {
                if (index === 0) ctx.moveTo(point.x, point.y);
                else ctx.lineTo(point.x, point.y);
            });
            ctx.lineTo(points[points.length - 1].x, height - padding.bottom);
            ctx.lineTo(points[0].x, height - padding.bottom);
            ctx.closePath();
            ctx.fillStyle = gradient;
            ctx.fill();
            ctx.beginPath();
            points.forEach(function (point, index) {
                if (index === 0) ctx.moveTo(point.x, point.y);
                else ctx.lineTo(point.x, point.y);
            });
            ctx.strokeStyle = colors.primary;
            ctx.lineWidth = 3;
            ctx.stroke();
            points.forEach(function (point) {
                ctx.beginPath();
                ctx.fillStyle = colors.accent;
                ctx.arc(point.x, point.y, 4, 0, Math.PI * 2);
                ctx.fill();
            });
        } else {
            const gap = 12;
            const barWidth = Math.max(18, (chartWidth - gap * (values.length - 1)) / values.length);
            values.forEach(function (value, index) {
                const barHeight = (value / maxValue) * chartHeight;
                const x = padding.left + index * (barWidth + gap);
                const y = padding.top + chartHeight - barHeight;
                const gradient = ctx.createLinearGradient(0, y, 0, y + barHeight);
                gradient.addColorStop(0, colors.primary);
                gradient.addColorStop(1, colors.accent);
                ctx.fillStyle = gradient;
                ctx.fillRect(x, y, barWidth, barHeight);
            });
        }

        ctx.fillStyle = colors.muted;
        ctx.textAlign = 'center';
        labels.forEach(function (label, index) {
            if (index % Math.ceil(labels.length / 5 || 1) !== 0) return;
            const x = padding.left + (chartWidth / Math.max(1, labels.length - 1)) * index;
            ctx.fillText(String(label).slice(0, 10), x, height - 14);
        });
    }

    const adminCharts = Array.from(document.querySelectorAll('[data-admin-chart]'));
    if (adminCharts.length) {
        const renderCharts = function () {
            adminCharts.forEach(drawAdminChart);
        };
        renderCharts();
        window.addEventListener('resize', function () {
            clearTimeout(window.munchoChartResize);
            window.munchoChartResize = setTimeout(renderCharts, 160);
        });
        if (themeButtons.length) {
            themeButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    setTimeout(renderCharts, 40);
                });
            });
        }
    }

    document.querySelectorAll('.admin-table-wrap table').forEach(function (table) {
        const body = table.querySelector('tbody');
        if (!body) return;

        const rows = Array.from(body.querySelectorAll('tr'));
        const pageSize = 10;
        if (rows.length <= pageSize) return;

        let page = 0;
        const pageCount = Math.ceil(rows.length / pageSize);
        const controls = document.createElement('div');
        controls.className = 'admin-pagination';
        const prev = document.createElement('button');
        const next = document.createElement('button');
        const label = document.createElement('span');
        prev.type = 'button';
        next.type = 'button';
        prev.textContent = 'Previous';
        next.textContent = 'Next';
        controls.append(prev, label, next);
        table.closest('.admin-table-wrap').after(controls);

        function renderPage() {
            rows.forEach(function (row, index) {
                row.hidden = index < page * pageSize || index >= (page + 1) * pageSize;
            });
            label.textContent = 'Page ' + (page + 1) + ' of ' + pageCount;
            prev.disabled = page === 0;
            next.disabled = page >= pageCount - 1;
        }

        prev.addEventListener('click', function () {
            page = Math.max(0, page - 1);
            renderPage();
        });
        next.addEventListener('click', function () {
            page = Math.min(pageCount - 1, page + 1);
            renderPage();
        });
        renderPage();
    });
})();
