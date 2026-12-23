/* ICNHAEM-2027 — shared UI behaviour */
(function () {
    'use strict';

    /* ---------- Mobile navigation ---------- */
    var toggle = document.querySelector('.menu-toggle');
    var mobileNav = document.querySelector('.mobile-nav');
    var header = document.querySelector('.site-header');

    function closeMenu() {
        if (!toggle || !mobileNav) return;
        mobileNav.classList.remove('open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Open menu');
        document.body.classList.remove('nav-open');
    }

    if (toggle && mobileNav) {
        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var isOpen = mobileNav.classList.toggle('open');
            toggle.setAttribute('aria-expanded', String(isOpen));
            toggle.setAttribute('aria-label', isOpen ? 'Close menu' : 'Open menu');
            document.body.classList.toggle('nav-open', isOpen);
        });
        mobileNav.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', closeMenu);
        });
        document.addEventListener('click', function (e) {
            if (mobileNav.classList.contains('open') &&
                !mobileNav.contains(e.target) && !toggle.contains(e.target)) {
                closeMenu();
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeMenu();
        });
        window.addEventListener('resize', function () {
            if (window.innerWidth > 980) closeMenu();
        });
    }

    /* ---------- Header shadow on scroll ---------- */
    function onScroll() {
        if (header) header.classList.toggle('scrolled', window.scrollY > 8);
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    /* ---------- Active navigation state (Supports clean URLs /about and .html URLs) ---------- */
    function normalizeRoute(path) {
        var clean = String(path || '').split('?')[0].split('#')[0].replace(/\/+$|^\/+/g, '').toLowerCase();
        if (clean === '' || clean === 'index' || clean === 'index.html' || clean === 'index.php') return 'home';
        return clean.replace(/\.html$/, '');
    }
    var currentRoute = normalizeRoute(location.pathname);
    if (currentRoute === 'home' && location.hash && location.hash.toLowerCase() === '#faq') {
        location.replace('/faq');
        return;
    }
    document.querySelectorAll('.nav-link, .mobile-nav a').forEach(function (link) {
        if (link.classList.contains('mobile-cta')) return;
        var targetRoute = normalizeRoute(link.getAttribute('href') || '');
        link.classList.toggle('active', targetRoute === currentRoute);
    });

    /* ---------- Countdown to 18 March 2027 ---------- */
    var targetDate = new Date('2027-03-18T09:00:00+05:30').getTime();
    var ids = ['days', 'hours', 'mins', 'secs'];
    var nodes = {};
    ids.forEach(function (id) { nodes[id] = document.getElementById('count-' + id); });

    function pad(n) { return n < 10 ? '0' + n : String(n); }

    function tick() {
        var distance = targetDate - Date.now();
        if (distance <= 0) {
            ids.forEach(function (id) { if (nodes[id]) nodes[id].textContent = '00'; });
            var label = document.getElementById('count-status');
            if (label) label.textContent = 'ICNHAEM-2027 is now underway at Banaras Hindu University!';
            return;
        }
        var days = Math.floor(distance / 86400000);
        var hours = Math.floor((distance % 86400000) / 3600000);
        var mins = Math.floor((distance % 3600000) / 60000);
        var secs = Math.floor((distance % 60000) / 1000);
        if (nodes.days) nodes.days.textContent = pad(days);
        if (nodes.hours) nodes.hours.textContent = pad(hours);
        if (nodes.mins) nodes.mins.textContent = pad(mins);
        if (nodes.secs) nodes.secs.textContent = pad(secs);
    }
    if (nodes.days) {
        tick();
        window.setInterval(tick, 1000);
    }

    /* ---------- Committee tabs & live filter (about.html) ---------- */
    var tabButtons = document.querySelectorAll('.tab-btn[data-tab]');
    var panes = document.querySelectorAll('.committee-pane');
    var searchInput = document.getElementById('committeeSearch');

    function filterCommittee() {
        if (!searchInput) return;
        var q = searchInput.value.trim().toLowerCase();
        panes.forEach(function (pane) {
            pane.querySelectorAll('li').forEach(function (li) {
                li.style.display = li.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
            });
        });
    }

    tabButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var targetId = btn.getAttribute('data-tab');
            tabButtons.forEach(function (b) { b.classList.remove('active'); });
            panes.forEach(function (p) { p.classList.remove('active'); });
            btn.classList.add('active');
            var activePane = document.getElementById(targetId);
            if (activePane) activePane.classList.add('active');
            filterCommittee();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', filterCommittee);
    }

    /* ---------- Scroll reveal ---------- */
    var reveals = document.querySelectorAll('.reveal');
    if (reveals.length) {
        if (!('IntersectionObserver' in window) ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            reveals.forEach(function (el) { el.classList.add('visible'); });
        } else {
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('visible');
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.06, rootMargin: '0px 0px -30px 0px' });
            reveals.forEach(function (el) { observer.observe(el); });
        }
    }

    /* ---------- Contact form mailto ---------- */
    var contactForm = document.getElementById('contactForm');
    if (contactForm) {
        contactForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!contactForm.reportValidity()) return;
            var data = new FormData(contactForm);
            var name = String(data.get('name') || '').trim();
            var email = String(data.get('email') || '').trim();
            var subject = String(data.get('subject') || 'General enquiry').trim();
            var message = String(data.get('message') || '').trim();
            var body = 'Name: ' + name + '\nEmail: ' + email + '\n\n' + message;
            window.location.href = 'mailto:info@icnhaem2027.com?subject=' +
                encodeURIComponent('[ICNHAEM-2027] ' + subject) +
                '&body=' + encodeURIComponent(body);
            var status = document.getElementById('contactStatus');
            if (status) {
                status.textContent = 'Your e-mail app should open now. If it does not, please write directly to info@icnhaem2027.com.';
                status.classList.add('show');
            }
        });
    }

    /* ---------- Live Total Visits Counter ---------- */
    var visitEl = document.getElementById('visitCount');
    if (visitEl) {
        fetch('api/visits.php', { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (data && typeof data.visits === 'number') {
                    visitEl.textContent = data.visits.toLocaleString('en-IN');
                }
            })
            .catch(function () {
                visitEl.textContent = '1';
            });
    }

    /* ---------- Site-Wide Abstract Accepted Notification Banner (Works Logged-In OR Logged-Out via Device Token) ---------- */
    (function checkAcceptedNotice() {
        fetch('api/notifications.php?t=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || !data.has_accepted || !data.accepted_abstracts || !data.accepted_abstracts.length) {
                    return;
                }
                var accepted = data.accepted_abstracts;
                var dismissKey = 'icnhaem_dismissed_acc_' + accepted.map(function (a) { return a.id; }).join('_');
                try {
                    if (localStorage.getItem(dismissKey) === '1') return;
                } catch (e) {}

                var idsText = accepted.map(function (a) { return a.id; }).join(', ');
                var banner = document.createElement('div');
                banner.className = 'accept-notify-banner';
                banner.setAttribute('role', 'status');
                banner.setAttribute('aria-live', 'polite');

                var inner = document.createElement('div');
                inner.className = 'container accept-notify-inner';

                var msgWrap = document.createElement('div');
                msgWrap.className = 'accept-notify-msg';

                var icon = document.createElement('span');
                icon.className = 'material-symbols-rounded accept-notify-icon';
                icon.setAttribute('aria-hidden', 'true');
                icon.textContent = 'verified';

                var textSpan = document.createElement('span');
                var strong = document.createElement('strong');
                strong.textContent = 'Congratulations! Abstract Accepted (' + idsText + ')';
                textSpan.appendChild(strong);
                textSpan.appendChild(document.createTextNode(' — Your abstract for ICNHAEM-2027 has been accepted by the scientific committee.'));

                msgWrap.appendChild(icon);
                msgWrap.appendChild(textSpan);

                var actions = document.createElement('div');
                actions.className = 'accept-notify-actions';

                var regLink = document.createElement('a');
                regLink.href = '/registration';
                regLink.className = 'btn btn-gold btn-small';
                regLink.textContent = 'Complete Registration';

                var closeBtn = document.createElement('button');
                closeBtn.type = 'button';
                closeBtn.className = 'accept-notify-close';
                closeBtn.setAttribute('aria-label', 'Dismiss acceptance notification');
                closeBtn.innerHTML = '<span class="material-symbols-rounded" aria-hidden="true">close</span>';
                closeBtn.addEventListener('click', function () {
                    banner.remove();
                    try { localStorage.setItem(dismissKey, '1'); } catch (e) {}
                });

                actions.appendChild(regLink);
                actions.appendChild(closeBtn);
                inner.appendChild(msgWrap);
                inner.appendChild(actions);
                banner.appendChild(inner);

                var ticker = document.querySelector('.news-ticker');
                if (ticker && ticker.parentNode) {
                    ticker.parentNode.insertBefore(banner, ticker.nextSibling);
                } else if (header && header.parentNode) {
                    header.parentNode.insertBefore(banner, header.nextSibling);
                } else {
                    document.body.insertBefore(banner, document.body.firstChild);
                }
            })
            .catch(function () {});
    })();

    /* ---------- WebMCP In-Browser Agent Tool Registration (document.modelContext + navigator.modelContext) ---------- */
    (function registerWebMcpTools() {
        function mcpResult(obj) {
            return { content: [{ type: 'text', text: JSON.stringify(obj) }] };
        }
        var tools = [
            {
                name: 'get_conference_overview',
                description: 'Get official overview, dates, venue, dedication, and key page URLs for ICNHAEM-2027 at Banaras Hindu University.',
                inputSchema: { type: 'object', properties: {}, additionalProperties: false },
                annotations: { readOnlyHint: true },
                execute: async function () {
                    return mcpResult({
                        name: 'ICNHAEM-2027',
                        fullName: 'International Conference on Nanomaterials, Hydrogen and Advanced Energy Materials and Devices',
                        dates: '18-20 March 2027',
                        venue: 'Department of Physics, Banaras Hindu University, Varanasi, Uttar Pradesh, India',
                        dedicatedTo: 'Padma Shri Prof. O. N. Srivastava (31.12.1942 - 24.04.2021)',
                        email: 'info@icnhaem2027.com',
                        pages: {
                            home: 'https://icnhaem2027.com/',
                            about: 'https://icnhaem2027.com/about',
                            abstract: 'https://icnhaem2027.com/abstract',
                            registration: 'https://icnhaem2027.com/registration',
                            faq: 'https://icnhaem2027.com/faq',
                            portal: 'https://icnhaem2027.com/portal',
                            contact: 'https://icnhaem2027.com/contact',
                            terms: 'https://icnhaem2027.com/terms'
                        }
                    });
                }
            },
            {
                name: 'get_important_dates',
                description: 'Get official ICNHAEM-2027 abstract submission, acceptance notification, and conference dates.',
                inputSchema: { type: 'object', properties: {}, additionalProperties: false },
                annotations: { readOnlyHint: true },
                execute: async function () {
                    return mcpResult({
                        dates: [
                            { milestone: 'Abstract Submission Opens', date: '2026-12-08' },
                            { milestone: 'Abstract Closing Date', date: '2027-01-30' },
                            { milestone: 'Intimation of Acceptance', date: '2027-02-04' },
                            { milestone: 'Registration Deadline', date: 'To Be Announced' },
                            { milestone: 'Conference Dates', date: '2027-03-18 to 2027-03-20' }
                        ]
                    });
                }
            },
            {
                name: 'get_registration_fees',
                description: 'Get official ICNHAEM-2027 registration fee categories and amounts.',
                inputSchema: { type: 'object', properties: {}, additionalProperties: false },
                annotations: { readOnlyHint: true },
                execute: async function () {
                    return mcpResult({
                        currency: 'INR',
                        categories: [
                            { category: 'Faculty', amount: 5000, display: 'Rs. 5,000/-' },
                            { category: 'Post Doc.', amount: 3000, display: 'Rs. 3,000/-' },
                            { category: 'PhD Students', amount: 2500, display: 'Rs. 2,500/-', proofRequired: true }
                        ]
                    });
                }
            },
            {
                name: 'get_thematic_tracks',
                description: 'Get the four official scientific tracks of ICNHAEM-2027.',
                inputSchema: { type: 'object', properties: {}, additionalProperties: false },
                annotations: { readOnlyHint: true },
                execute: async function () {
                    return mcpResult({
                        tracks: [
                            { id: 'Track 01', title: 'Nanomaterials for Energy and Functional Applications' },
                            { id: 'Track 02', title: 'Hydrogen Generation, Storage and Utilization' },
                            { id: 'Track 03', title: 'Advanced Energy Materials and Storage Devices' },
                            { id: 'Track 04', title: 'Emerging and Sustainable Energy Technologies' }
                        ]
                    });
                }
            },
            {
                name: 'get_contact_information',
                description: 'Get official ICNHAEM-2027 organizing leadership contacts, email, and BHU travel details.',
                inputSchema: { type: 'object', properties: {}, additionalProperties: false },
                annotations: { readOnlyHint: true },
                execute: async function () {
                    return mcpResult({
                        email: 'info@icnhaem2027.com',
                        venue: 'Department of Physics, Banaras Hindu University, Varanasi, Uttar Pradesh, India',
                        leadership: [
                            { role: 'Convener', name: 'Dr. Anchal Srivastava', affiliation: 'BHU, Varanasi' },
                            { role: 'Co-Convener', name: 'Dr. M. A. Shaz', affiliation: 'BHU, Varanasi' },
                            { role: 'Organizing Secretary', name: 'Dr. Sterlin Leo Hudson', affiliation: 'BHU, Varanasi', phones: ['+91-88254 81467', '+91-94868 60214'] },
                            { role: 'Organizing Secretary', name: 'Dr. Ashish Bhatnagar', affiliation: 'JIIT, Noida', phones: ['+91-73559 03963'] }
                        ]
                    });
                }
            }
        ];

        function getBoundStore() {
            if (typeof window === 'undefined') return null;
            if (!window.__icnhaemWebMcpStore) {
                window.__icnhaemWebMcpStore = typeof WeakSet === 'function' ? new WeakSet() : [];
            }
            return window.__icnhaemWebMcpStore;
        }

        function isCtxBound(ctx) {
            var store = getBoundStore();
            if (!store) return false;
            return typeof store.has === 'function' ? store.has(ctx) : store.indexOf(ctx) !== -1;
        }

        function markCtxBound(ctx) {
            var store = getBoundStore();
            if (!store) return;
            if (typeof store.add === 'function') store.add(ctx);
            else if (store.indexOf(ctx) === -1) store.push(ctx);
        }

        function bindCtx(ctx) {
            if (!ctx || isCtxBound(ctx)) return;
            try {
                if (typeof ctx.registerTool === 'function') {
                    markCtxBound(ctx);
                    tools.forEach(function (tool) {
                        try { ctx.registerTool(tool); } catch (e) {}
                    });
                } else if (typeof ctx.provideContext === 'function') {
                    markCtxBound(ctx);
                    ctx.provideContext({ tools: tools });
                }
            } catch (err) {}
        }

        function run() {
            var list = [];
            try { if (typeof navigator !== 'undefined' && navigator.modelContext) list.push(navigator.modelContext); } catch (e) {}
            try { if (typeof document !== 'undefined' && document.modelContext && list.indexOf(document.modelContext) === -1) list.push(document.modelContext); } catch (e) {}
            list.forEach(bindCtx);
        }

        run();
        document.addEventListener('DOMContentLoaded', run);
        window.addEventListener('load', run);
    })();

    /* ---------- One-Click Add to Calendar (.ics) Generator ---------- */
    (function initCalendarDownloads() {
        var btns = document.querySelectorAll('[data-ics]');
        if (!btns.length) return;

        function buildIcs(mode) {
            var events = [];
            if (mode === 'conference' || mode === 'all') {
                events.push([
                    'BEGIN:VEVENT',
                    'UID:icnhaem2027-conference@icnhaem2027.com',
                    'DTSTAMP:20261208T000000Z',
                    'DTSTART;VALUE=DATE:20270318',
                    'DTEND;VALUE=DATE:20270321',
                    'SUMMARY:ICNHAEM-2027 — Banaras Hindu University, Varanasi',
                    'LOCATION:Department of Physics, Banaras Hindu University, Varanasi, Uttar Pradesh 221005, India',
                    'DESCRIPTION:International Conference on Nanomaterials, Hydrogen and Advanced Energy Materials and Devices (ICNHAEM-2027). Official Website: https://icnhaem2027.com/',
                    'URL:https://icnhaem2027.com/',
                    'END:VEVENT'
                ].join('\r\n'));
            }
            if (mode === 'deadline' || mode === 'all') {
                events.push([
                    'BEGIN:VEVENT',
                    'UID:icnhaem2027-abstract-deadline@icnhaem2027.com',
                    'DTSTAMP:20261208T000000Z',
                    'DTSTART;VALUE=DATE:20270130',
                    'DTEND;VALUE=DATE:20270131',
                    'SUMMARY:ICNHAEM-2027 Abstract Submission Closing Date',
                    'LOCATION:https://icnhaem2027.com/abstract',
                    'DESCRIPTION:Final date to submit or revise abstracts for ICNHAEM-2027 (Banaras Hindu University, Varanasi). Submit at https://icnhaem2027.com/abstract',
                    'URL:https://icnhaem2027.com/abstract',
                    'END:VEVENT'
                ].join('\r\n'));
            }
            return [
                'BEGIN:VCALENDAR',
                'VERSION:2.0',
                'PRODID:-//ICNHAEM-2027//BHU Varanasi//EN',
                'CALSCALE:GREGORIAN',
                'METHOD:PUBLISH',
                events.join('\r\n'),
                'END:VCALENDAR',
                ''
            ].join('\r\n');
        }

        btns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var mode = btn.getAttribute('data-ics') || 'conference';
                var content = buildIcs(mode);
                var blob = new Blob([content], { type: 'text/calendar;charset=utf-8' });
                var url = URL.createObjectURL(blob);
                var a = document.createElement('a');
                a.href = url;
                a.download = mode === 'deadline' ? 'ICNHAEM-2027-Abstract-Deadline.ics' : 'ICNHAEM-2027-BHU-Conference.ics';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
            });
        });
    })();

    /* ---------- Lightweight PWA Service Worker Registration ---------- */
    if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js').catch(function () {});
        });
    }
})();
