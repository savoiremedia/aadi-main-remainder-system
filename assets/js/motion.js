/**
 * AADi Reminder System — Premium Motion Engine v2
 * Scroll reveal · Navbar scroll shadow · Ripple · Counter animation
 */
(function () {
    'use strict';

    /* 1. Navbar scroll shadow */
    function initNavbarScroll() {
        const navbar = document.querySelector('.admin-navbar');
        const content = document.getElementById('admin-content');
        if (!navbar || !content) return;
        content.addEventListener('scroll', function () {
            navbar.classList.toggle('scrolled', content.scrollTop > 10);
        }, { passive: true });
    }

    /* 2. Intersection Observer — scroll reveal */
    function initReveal() {
        const els = document.querySelectorAll('.reveal');
        if (!els.length) return;
        const io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) {
                    e.target.classList.add('is-visible');
                    io.unobserve(e.target);
                }
            });
        }, { threshold: 0.05, rootMargin: '0px' });
        els.forEach(function (el) { io.observe(el); });
    }

    /* 3. Auto-tag elements as reveal */
    function tagRevealElements() {
        document.querySelectorAll('.kpi-card').forEach(function (el, i) {
            el.classList.add('reveal', 'reveal-delay-' + Math.min(i + 1, 6));
        });
        document.querySelectorAll('.expiry-window-card').forEach(function (el, i) {
            el.classList.add('reveal', 'reveal-delay-' + Math.min(i + 1, 4));
        });
        // .custom-table-card intentionally excluded — contains interactive UI (Actions toolbar, table)
        // tagging it reveal causes opacity:0 if IntersectionObserver doesn't fire on load
    }

    /* 4. Ripple effect */
    function initRipple() {
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.btn-custom-primary, .btn-primary, .btn-outline-success, .btn-outline-danger, .btn-outline-secondary');
            if (!btn) return;
            var rect = btn.getBoundingClientRect();
            var size = Math.max(rect.width, rect.height) * 2;
            var x = e.clientX - rect.left - size / 2;
            var y = e.clientY - rect.top - size / 2;
            var ripple = document.createElement('span');
            ripple.className = 'ripple-effect';
            ripple.style.cssText = 'width:' + size + 'px;height:' + size + 'px;left:' + x + 'px;top:' + y + 'px;position:absolute;border-radius:50%;background:rgba(255,255,255,0.3);transform:scale(0);animation:rippleAnim 0.5s linear;pointer-events:none;';
            btn.appendChild(ripple);
            ripple.addEventListener('animationend', function () { ripple.remove(); });
        });
    }

    /* 5. Animated number counter */
    function animateCounter(el, target) {
        var start = performance.now();
        var duration = 900;
        function step(now) {
            var p = Math.min((now - start) / duration, 1);
            var eased = 1 - Math.pow(1 - p, 3);
            el.textContent = Math.round(target * eased).toLocaleString();
            if (p < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    function initCounters() {
        document.querySelectorAll('.kpi-number').forEach(function (el) {
            var raw = parseInt(el.textContent.replace(/,/g, ''), 10);
            if (isNaN(raw) || raw === 0) return;
            el.textContent = '0';
            setTimeout(function () { animateCounter(el, raw); }, 300);
        });
    }

    /* 6. Sidebar nav stagger */
    function initSidebarStagger() {
        document.querySelectorAll('#admin-sidebar ul.components li').forEach(function (li, i) {
            li.style.opacity = '0';
            li.style.transform = 'translateX(-10px)';
            li.style.transition = 'opacity 0.3s ease ' + (0.05 + i * 0.07) + 's, transform 0.3s ease ' + (0.05 + i * 0.07) + 's';
            requestAnimationFrame(function () {
                li.style.opacity = '1';
                li.style.transform = 'translateX(0)';
            });
        });
    }

    /* 7. Page header entrance */
    function initPageHeader() {
        var header = document.querySelector('.dash-header');
        if (!header) return;
        header.style.cssText += 'opacity:0;transform:translateY(-10px);transition:opacity 0.4s ease,transform 0.4s ease;';
        requestAnimationFrame(function () {
            header.style.opacity = '1';
            header.style.transform = 'translateY(0)';
        });
    }

    /* 8. Expiry bar animation */
    function initExpiryBars() {
        document.querySelectorAll('.expiry-window-bar div').forEach(function (bar) {
            var target = bar.style.width;
            bar.style.width = '0';
            setTimeout(function () { bar.style.width = target; }, 500);
        });
    }

    /* 9. Smooth scroll */
    function initSmoothScroll() {
        document.querySelectorAll('a[href^="#"]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                var target = document.querySelector(this.getAttribute('href'));
                if (target) { e.preventDefault(); target.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            });
        });
    }

    /* Init */
    document.addEventListener('DOMContentLoaded', function () {
        initNavbarScroll();
        tagRevealElements();
        initReveal();
        initRipple();
        initCounters();
        initSidebarStagger();
        initPageHeader();
        initExpiryBars();
        initSmoothScroll();
    });

}());
