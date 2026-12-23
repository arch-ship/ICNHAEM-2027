/* ==========================================================================
   ICNHAEM-2027 — Modular Living UI Engine (v5.5)
   1. Scroll Progress Bar
   2. Graphene Lattice Hero Canvas (Exact Demo Physics — No Play/Pause Button)
   3. Editorial Architectural Track Showcase (Static SVG + Spotlight Hover + Dossier)
   4. Plan Your Attendance 5-Step Journey Rail + Living Fee Cards
   ========================================================================== */
(function () {
    'use strict';

    var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ======================================================================
       MODULE 1: SUBTLE TOP SCROLL PROGRESS BAR
       ====================================================================== */
    function initScrollProgress() {
        var bar = document.getElementById('scrollProgress');
        if (!bar) {
            bar = document.createElement('div');
            bar.id = 'scrollProgress';
            bar.className = 'scroll-progress';
            bar.setAttribute('aria-hidden', 'true');
            document.body.insertBefore(bar, document.body.firstChild);
        }
        window.addEventListener('scroll', function () {
            var max = document.documentElement.scrollHeight - window.innerHeight;
            bar.style.width = (max > 0 ? Math.min(100, (window.scrollY / max) * 100) : 0) + '%';
        }, { passive: true });
    }

    /* ======================================================================
       MODULE 2: EXACT GRAPHENE LATTICE CANVAS (Hero & Ambient Page Heroes)
       ====================================================================== */
    function mountGrapheneLattice(canvas, container, isAmbient) {
        if (!canvas || !container) return;
        var ctx = canvas.getContext('2d');
        if (!ctx) return;

        var gW = 0, gH = 0;
        var gPointer = { x: -999, y: -999, active: false };
        var gNodes = [];
        var gRipples = [];

        function resize() {
            var r = container.getBoundingClientRect();
            if (r.width < 10 || r.height < 10) return;
            gW = r.width;
            gH = r.height;
            var dpr = Math.min(window.devicePixelRatio || 1, 2);
            canvas.width = Math.floor(gW * dpr);
            canvas.height = Math.floor(gH * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            gNodes = [];
            var sx = isAmbient ? 80 : 72;
            var sy = isAmbient ? 68 : 62;
            for (var row = -1; row * sy < gH + sy; row++) {
                for (var col = -1; col * sx < gW + sx; col++) {
                    var ox = col * sx + (row % 2 ? sx * 0.5 : 0);
                    var oy = row * sy;
                    gNodes.push({
                        bx: ox,
                        by: oy,
                        x: ox,
                        y: oy,
                        p: col * 0.45 + row * 0.65,
                        gold: ((col * 7 + row * 11) % 9 === 0)
                    });
                }
            }
        }

        function draw(sec) {
            ctx.clearRect(0, 0, gW, gH);
            var tm = sec;

            for (var i = 0; i < gNodes.length; i++) {
                var n = gNodes[i];
                var amp = isAmbient ? 2.6 : 4.5;
                var tx = n.bx + Math.sin(tm * 0.85 + n.p) * amp;
                var ty = n.by + Math.cos(tm * 0.75 + n.p) * amp;
                if (!isAmbient && gPointer.active) {
                    var dx = gPointer.x - tx;
                    var dy = gPointer.y - ty;
                    var dist = Math.hypot(dx, dy);
                    if (dist < 175 && dist > 1) {
                        var pull = (1 - dist / 175) * 16;
                        tx += (dx / dist) * pull;
                        ty += (dy / dist) * pull;
                    }
                }
                n.x += (tx - n.x) * 0.14;
                n.y += (ty - n.y) * 0.14;
            }

            var maxEdge = isAmbient ? 92 : 84;
            var baseEdgeAlpha = isAmbient ? 0.13 : 0.2;
            var lineBoost = isAmbient ? 0.03 : 0.05;
            ctx.lineWidth = 1;

            for (var a = 0; a < gNodes.length; a++) {
                var na = gNodes[a];
                for (var b = a + 1; b < gNodes.length; b++) {
                    var nb = gNodes[b];
                    if (Math.abs(na.x - nb.x) > maxEdge || Math.abs(na.y - nb.y) > maxEdge) continue;
                    var d = Math.hypot(na.x - nb.x, na.y - nb.y);
                    if (d < maxEdge) {
                        var nearCursor = (!isAmbient && gPointer.active)
                            ? Math.max(0, 1 - Math.hypot((na.x + nb.x) / 2 - gPointer.x, (na.y + nb.y) / 2 - gPointer.y) / 180)
                            : 0;
                        var edgeFade = Math.min(1, (maxEdge - d) / 8);
                        var alpha = Math.min(0.85, (1 - d / maxEdge) * (baseEdgeAlpha + nearCursor * 0.45) + lineBoost * edgeFade);
                        ctx.strokeStyle = 'rgba(245, 201, 99,' + alpha.toFixed(3) + ')';
                        ctx.beginPath();
                        ctx.moveTo(na.x, na.y);
                        ctx.lineTo(nb.x, nb.y);
                        ctx.stroke();
                    }
                }
            }

            for (var k = 0; k < gNodes.length; k++) {
                var nd = gNodes[k];
                var cBoost = (!isAmbient && gPointer.active)
                    ? Math.max(0, 1 - Math.hypot(nd.x - gPointer.x, nd.y - gPointer.y) / 160)
                    : 0;
                ctx.beginPath();
                ctx.arc(nd.x, nd.y, (nd.gold ? 3 : 1.7) + cBoost * 1.8, 0, Math.PI * 2);
                ctx.fillStyle = (nd.gold || cBoost > 0.3)
                    ? (isAmbient ? 'rgba(245, 201, 99, 0.55)' : 'rgba(245, 201, 99, 0.9)')
                    : (isAmbient ? 'rgba(255, 232, 179, 0.24)' : 'rgba(255, 232, 179, 0.38)');
                ctx.fill();
            }

            for (var r = gRipples.length - 1; r >= 0; r--) {
                var rp = gRipples[r];
                rp.r += 3.5;
                rp.a *= 0.94;
                ctx.beginPath();
                ctx.arc(rp.x, rp.y, rp.r, 0, Math.PI * 2);
                ctx.strokeStyle = 'rgba(245, 201, 99,' + rp.a.toFixed(3) + ')';
                ctx.lineWidth = 1.6;
                ctx.stroke();
                if (rp.a < 0.03) gRipples.splice(r, 1);
            }
        }

        if (!isAmbient) {
            container.addEventListener('pointermove', function (e) {
                var r = container.getBoundingClientRect();
                gPointer.x = e.clientX - r.left;
                gPointer.y = e.clientY - r.top;
                gPointer.active = true;
            });
            container.addEventListener('pointerleave', function () {
                gPointer.active = false;
            });
            container.addEventListener('click', function (e) {
                if (e.target.closest('a, button')) return;
                var r = container.getBoundingClientRect();
                gRipples.push({ x: e.clientX - r.left, y: e.clientY - r.top, r: 8, a: 0.85 });
            });
        }

        var resizeTimer = null;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(resize, 120);
        }, { passive: true });

        resize();
        function loop(ts) {
            if (!document.hidden) draw(ts * 0.001);
            window.requestAnimationFrame(loop);
        }
        window.requestAnimationFrame(loop);
    }

    function initGrapheneHeroes() {
        var mainCanvas = document.getElementById('grapheneCanvas');
        var mainHero = mainCanvas ? mainCanvas.closest('.hero') : null;
        if (mainCanvas && mainHero) {
            mountGrapheneLattice(mainCanvas, mainHero, false);
        }
        document.querySelectorAll('.page-hero[data-living-hero="ambient"]').forEach(function (ph) {
            var c = ph.querySelector('canvas.graphene-canvas');
            if (!c) {
                c = document.createElement('canvas');
                c.className = 'graphene-canvas';
                c.setAttribute('aria-hidden', 'true');
                ph.insertBefore(c, ph.firstChild);
            }
            mountGrapheneLattice(c, ph, true);
        });
    }

    /* ======================================================================
       MODULE 3: EDITORIAL ARCHITECTURAL TRACK SHOWCASE (FOUR PILLARS)
       Zero moving canvas — Static bespoke SVGs + Tactile Spotlight + Dossier
       ====================================================================== */
    var TRACK_SVGS = [
        '<svg width="30" height="30" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><polygon points="32,8 52,19.5 52,44.5 32,56 12,44.5 12,19.5"/><polygon points="32,19 43,25.5 43,38.5 32,45 21,38.5 21,25.5"/><circle cx="32" cy="32" r="3.5" fill="currentColor"/></svg>',
        '<svg width="30" height="30" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M32 9 C44 22 50 32 50 40 A18 18 0 0 1 14 40 C14 32 20 22 32 9 Z"/><circle cx="26" cy="40" r="4" fill="currentColor"/><circle cx="38" cy="40" r="4" fill="currentColor"/><line x1="30" y1="40" x2="34" y2="40"/></svg>',
        '<svg width="30" height="30" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><rect x="14" y="16" width="36" height="38" rx="6"/><line x1="25" y1="10" x2="39" y2="10" stroke-linecap="round"/><path d="M34 24 L25 36 H33 L30 46 L39 34 H31 Z" fill="currentColor" stroke="none"/></svg>',
        '<svg width="30" height="30" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><circle cx="32" cy="32" r="11"/><line x1="32" y1="8" x2="32" y2="15" stroke-linecap="round"/><line x1="32" y1="49" x2="32" y2="56" stroke-linecap="round"/><line x1="8" y1="32" x2="15" y2="32" stroke-linecap="round"/><line x1="49" y1="32" x2="56" y2="32" stroke-linecap="round"/><line x1="15" y1="15" x2="20" y2="20" stroke-linecap="round"/><line x1="44" y1="44" x2="49" y2="49" stroke-linecap="round"/><line x1="49" y1="15" x2="44" y2="20" stroke-linecap="round"/><line x1="20" y1="44" x2="15" y2="49" stroke-linecap="round"/></svg>'
    ];

    var TRACKS = [
        {
            num: '01',
            kicker: 'Track 01 · Nanomaterials',
            title: 'Nanomaterials for Energy and Functional Applications',
            summary: 'Precision synthesis, 2D layered heterostructures, and atomic-level surface functionalization engineered for high-efficiency energy conversion.',
            tags: ['Graphene & MXenes', 'Nanocomposites', 'Surface Doping'],
            subs: [
                'Synthesis and design of nanostructured materials (nanoparticles, nanowires, nanosheets)',
                '2D materials (graphene, MXenes, TMDs, silicene) and their heterostructures',
                'Nanocomposites and hybrid nanostructures for energy applications',
                'Surface engineering, doping, and defect functionalization of materials'
            ]
        },
        {
            num: '02',
            kicker: 'Track 02 · Hydrogen',
            title: 'Hydrogen Generation, Storage and Utilization',
            summary: 'Next-generation catalysts for green hydrogen production, solid-state hydride and porous storage media, and high-durability fuel cell systems.',
            tags: ['Water Splitting', 'Metal Hydrides', 'Fuel Cells'],
            subs: [
                'Electrocatalytic and photocatalytic water splitting for hydrogen production',
                'Metal hydrides, complex hydrides, and MOF/porous materials for hydrogen storage',
                'Hydrogen adsorption/desorption kinetics, thermodynamics and reversibility',
                'Fuel cells and hydrogen-based electrochemical energy conversion devices'
            ]
        },
        {
            num: '03',
            kicker: 'Track 03 · Energy Storage',
            title: 'Advanced Energy Materials and Storage Devices',
            summary: 'Beyond-lithium battery chemistries, solid-state electrolytes, high-rate supercapacitors, and interface-engineered electrode architectures.',
            tags: ['Li / Na / K-Ion', 'Supercapacitors', 'Solid-State'],
            subs: [
                'Lithium-ion, sodium-ion, potassium-ion and beyond-lithium battery technologies',
                'Supercapacitors, hybrid capacitors and high-power energy storage systems',
                'Solid-state electrolyte and next-generation battery architectures',
                'Electrode materials design, interface engineering and performance optimization'
            ]
        },
        {
            num: '04',
            kicker: 'Track 04 · Sustainable Energy',
            title: 'Emerging and Sustainable Energy Technologies',
            summary: 'Eco-friendly green synthesis routes, high-efficiency photovoltaic and thermoelectric harvesters, grid-scale redox flow, and wearable energy systems.',
            tags: ['Photovoltaics', 'Redox Flow', 'Wearable Energy'],
            subs: [
                'Nanomaterials for photovoltaics, thermoelectric and energy harvesting',
                'Redox flow batteries and grid-scale energy storage solutions',
                'Green synthesis routes and eco-friendly/sustainable energy materials',
                'Integration of nanomaterials in flexible, wearable and miniaturized energy devices'
            ]
        }
    ];

    function initArchitecturalPillars() {
        var roots = document.querySelectorAll('[data-pillars-showcase]');
        if (!roots.length) return;

        roots.forEach(function (root) {
            var tabs = Array.prototype.slice.call(root.querySelectorAll('.pillar-tab'));
            var gridEl = root.querySelector('.pillars-arch-grid');
            var dossierEl = root.querySelector('.pillar-dossier');
            var cards = Array.prototype.slice.call(root.querySelectorAll('.pillar-arch-card'));
            var activeIdx = 0;

            // Tactile CSS radial spotlight on pointer move (no canvas loop)
            cards.forEach(function (card) {
                card.addEventListener('pointermove', function (e) {
                    var r = card.getBoundingClientRect();
                    card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
                    card.style.setProperty('--my', (e.clientY - r.top) + 'px');
                });
                var inspectBtn = card.querySelector('[data-inspect-track]');
                if (inspectBtn) {
                    inspectBtn.addEventListener('click', function () {
                        showTrack(Number(inspectBtn.getAttribute('data-inspect-track')));
                    });
                }
            });

            function fillDossier(idx) {
                activeIdx = (idx + TRACKS.length) % TRACKS.length;
                var tr = TRACKS[activeIdx];
                if (!dossierEl) return;
                var setTxt = function (sel, txt) {
                    var el = dossierEl.querySelector(sel);
                    if (el) el.textContent = txt;
                };
                setTxt('[data-dos-num]', tr.num);
                setTxt('[data-dos-kicker]', tr.kicker);
                setTxt('[data-dos-title]', tr.title);
                setTxt('[data-dos-summary]', tr.summary);
                var emb = dossierEl.querySelector('[data-dos-emblem]');
                if (emb) emb.innerHTML = TRACK_SVGS[activeIdx];
                var tagsBox = dossierEl.querySelector('[data-dos-tags]');
                if (tagsBox) {
                    tagsBox.innerHTML = tr.tags.map(function (t) {
                        return '<span class="pillar-arch-tag">' + t + '</span>';
                    }).join('');
                }
                var subBox = dossierEl.querySelector('[data-dos-subs]');
                if (subBox) {
                    subBox.innerHTML = tr.subs.map(function (s, i) {
                        return '<div class="dossier-subcard"><span class="sub-idx">0' + (i + 1) + '</span><span>' + s + '</span></div>';
                    }).join('');
                }
                var cta = dossierEl.querySelector('[data-dos-cta]');
                if (cta) {
                    cta.innerHTML = 'Submit Abstract in Track ' + tr.num + ' <span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span>';
                }
            }

            function showAll() {
                tabs.forEach(function (t) {
                    var on = t.getAttribute('data-pillar-view') === 'all';
                    t.classList.toggle('is-active', on);
                    t.setAttribute('aria-selected', String(on));
                });
                if (gridEl) gridEl.style.display = 'grid';
                if (dossierEl) dossierEl.classList.remove('is-open');
            }

            function showTrack(idx) {
                fillDossier(idx);
                tabs.forEach(function (t) {
                    var on = t.getAttribute('data-pillar-view') === String(activeIdx);
                    t.classList.toggle('is-active', on);
                    t.setAttribute('aria-selected', String(on));
                });
                if (gridEl) gridEl.style.display = 'none';
                if (dossierEl) dossierEl.classList.add('is-open');
            }

            tabs.forEach(function (tab) {
                tab.addEventListener('click', function () {
                    var v = tab.getAttribute('data-pillar-view');
                    if (v === 'all') showAll();
                    else showTrack(Number(v));
                });
            });

            if (dossierEl) {
                var prevBtn = dossierEl.querySelector('[data-dos-prev]');
                var nextBtn = dossierEl.querySelector('[data-dos-next]');
                var backBtn = dossierEl.querySelector('[data-dos-all]');
                if (prevBtn) prevBtn.addEventListener('click', function () { showTrack(activeIdx - 1); });
                if (nextBtn) nextBtn.addEventListener('click', function () { showTrack(activeIdx + 1); });
                if (backBtn) backBtn.addEventListener('click', showAll);
            }
        });
    }

    /* ======================================================================
       MODULE 4: PLAN YOUR ATTENDANCE (Exact Demo 5-Step Journey + Fee Cards)
       ====================================================================== */
    var MILESTONES = [
        { s: '01', d: '08 Dec 2026', t: 'Abstract Opens', desc: 'Download the official one-page Word template (.docx) and submit original research across all four tracks.', cta: 'Submit Abstract', href: '/abstract' },
        { s: '02', d: '30 Jan 2027', t: 'Abstract Closing', desc: 'Final date for abstract submission and revising pending abstracts on the Participant Portal.', cta: 'Open Abstract Form', href: '/abstract' },
        { s: '03', d: '04 Feb 2027', t: 'Acceptance Notice', desc: 'Peer-review decisions are sent by e-mail and displayed live on your Participant Portal.', cta: 'Open Portal', href: '/portal' },
        { s: '04', d: 'TBA', t: 'Registration Deadline', desc: 'Complete delegate registration, upload payment proof, and download your official receipt.', cta: 'Register Now', href: '/registration' },
        { s: '05', d: '18–20 Mar 2027', t: 'ICNHAEM-2027 at BHU', desc: 'Three days of keynotes, oral/poster presentations, and scientific collaboration in Varanasi.', cta: 'Travel Guide', href: '/contact' }
    ];

    function initJourneyTimeline() {
        var rail = document.getElementById('journeyRail');
        var fill = document.getElementById('journeyFill');
        var titleEl = document.getElementById('msTitle');
        var descEl = document.getElementById('msDesc');
        var actEl = document.getElementById('msAction');
        if (!rail || !fill) return;

        var nodes = Array.prototype.slice.call(rail.querySelectorAll('.ms-node'));
        if (!nodes.length) return;

        function pickMs(i) {
            nodes.forEach(function (n, idx) {
                n.classList.toggle('active', idx === i);
                n.classList.toggle('passed', idx < i);
                n.setAttribute('aria-pressed', String(idx === i));
            });
            fill.style.width = (i * 21) + '%';
            var m = MILESTONES[i];
            if (!m) return;
            if (titleEl) titleEl.textContent = m.d + ' — ' + m.t;
            if (descEl) descEl.textContent = m.desc;
            if (actEl) {
                actEl.textContent = m.cta + ' \u2192';
                actEl.setAttribute('href', m.href);
            }
        }

        nodes.forEach(function (node, idx) {
            node.addEventListener('click', function () { pickMs(idx); });
            node.addEventListener('mouseenter', function () { pickMs(idx); });
        });
        pickMs(0);
    }

    function initFeeCards() {
        var cards = Array.prototype.slice.call(document.querySelectorAll('.fee-card[data-fee-key]'));
        if (!cards.length) return;

        var feeSelect = document.getElementById('fee_category');
        var feePaid = document.getElementById('fee_paid');

        function selectCard(card, syncForm) {
            cards.forEach(function (c) {
                var on = c === card;
                c.classList.toggle('selected', on);
                c.setAttribute('aria-pressed', String(on));
            });
            if (syncForm && feeSelect) {
                var optMatch = card.getAttribute('data-fee-option') || '';
                var amt = card.getAttribute('data-fee-amount') || '';
                for (var i = 0; i < feeSelect.options.length; i++) {
                    if (feeSelect.options[i].text.indexOf(optMatch) !== -1 || feeSelect.options[i].value.indexOf(optMatch) !== -1) {
                        feeSelect.selectedIndex = i;
                        feeSelect.dispatchEvent(new Event('change', { bubbles: true }));
                        break;
                    }
                }
                if (feePaid && amt) feePaid.value = amt;
            }
        }

        cards.forEach(function (card) {
            card.addEventListener('click', function (e) {
                if (e.target.closest('a')) return;
                selectCard(card, true);
                if (feeSelect) {
                    var formEl = document.getElementById('registrationForm');
                    if (formEl) formEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        // Auto-select category from ?category=faculty|postdoc|phd on /registration
        if (feeSelect) {
            var qCat = (new URLSearchParams(window.location.search).get('category') || '').toLowerCase();
            if (qCat) {
                var matched = cards.find(function (c) { return (c.getAttribute('data-fee-key') || '') === qCat; });
                if (matched) setTimeout(function () { selectCard(matched, true); }, 120);
            }
        }
    }

    /* ---------- Boot All Modules ---------- */
    function boot() {
        initScrollProgress();
        initGrapheneHeroes();
        initArchitecturalPillars();
        initJourneyTimeline();
        initFeeCards();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
