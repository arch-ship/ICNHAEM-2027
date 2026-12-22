/* ==========================================================================
   ICNHAEM-2027 — Modular Living UI Engine
   1. Graphene Lattice Interactive Hero Canvas (with Pause/Play control)
   2. Master-Detail Scientific Specimen Stage (4 Live Track Simulations)
   3. Interactive 5-Step Journey Timeline
   4. Living Registration Fee Cards (with /registration?category= auto-select)
   ========================================================================== */
(function () {
    'use strict';

    var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var motionPaused = prefersReduced;
    try {
        if (localStorage.getItem('icnhaem_motion_paused') === '1') motionPaused = true;
    } catch (e) {}

    /* ======================================================================
       MODULE 1: GRAPHENE LATTICE LIVING HERO & AMBIENT PAGE-HERO CANVAS
       ====================================================================== */
    function attachGrapheneLattice(canvas, container, isAmbient) {
        if (!canvas || !container) return null;
        var ctx = canvas.getContext('2d');
        if (!ctx) return null;

        var width = 0;
        var height = 0;
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        var nodes = [];
        var edges = [];
        var ripples = [];
        var pointer = { x: -9999, y: -9999, active: false };
        var rafId = null;
        var t = 0;

        function buildLattice() {
            var rect = container.getBoundingClientRect();
            width = Math.max(300, Math.floor(rect.width));
            height = Math.max(160, Math.floor(rect.height));
            canvas.width = Math.floor(width * dpr);
            canvas.height = Math.floor(height * dpr);
            canvas.style.width = width + 'px';
            canvas.style.height = height + 'px';
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            nodes = [];
            edges = [];

            var r = isAmbient ? 34 : (width < 640 ? 28 : 34);
            var dx = r * 1.5;
            var dy = r * Math.sqrt(3);
            var cols = Math.ceil(width / dx) + 3;
            var rows = Math.ceil(height / dy) + 3;
            var idxMap = {};

            for (var c = -1; c <= cols; c++) {
                for (var row = -1; row <= rows; row++) {
                    var cx = c * dx;
                    var cy = row * dy + (c % 2 !== 0 ? dy * 0.5 : 0);
                    // Build 2 basis atoms per honeycomb unit cell
                    var a1x = cx - r * 0.5;
                    var a1y = cy;
                    var a2x = cx + r * 0.5;
                    var a2y = cy;
                    var k1 = Math.round(a1x) + ',' + Math.round(a1y);
                    var k2 = Math.round(a2x) + ',' + Math.round(a2y);

                    if (idxMap[k1] === undefined) {
                        idxMap[k1] = nodes.length;
                        nodes.push({
                            bx: a1x, by: a1y, x: a1x, y: a1y,
                            phase: (c * 0.45 + row * 0.72),
                            accent: ((c * 7 + row * 13) & 15) === 0
                        });
                    }
                    if (idxMap[k2] === undefined) {
                        idxMap[k2] = nodes.length;
                        nodes.push({
                            bx: a2x, by: a2y, x: a2x, y: a2y,
                            phase: (c * 0.45 + row * 0.72 + 1.1),
                            accent: ((c * 11 + row * 5) & 15) === 0
                        });
                    }
                }
            }

            // Connect nearest-neighbor covalent carbon bonds (~r distance)
            var maxDist = r * 1.16;
            var maxDistSq = maxDist * maxDist;
            for (var i = 0; i < nodes.length; i++) {
                for (var j = i + 1; j < nodes.length; j++) {
                    var ddx = nodes[i].bx - nodes[j].bx;
                    if (Math.abs(ddx) > maxDist) continue;
                    var ddy = nodes[i].by - nodes[j].by;
                    if (Math.abs(ddy) > maxDist) continue;
                    var d2 = ddx * ddx + ddy * ddy;
                    if (d2 > 4 && d2 <= maxDistSq) {
                        edges.push([i, j]);
                    }
                }
            }
        }

        function drawFrame(advance) {
            if (advance) t += isAmbient ? 0.012 : 0.018;
            ctx.clearRect(0, 0, width, height);

            // Update ripples
            for (var rIdx = ripples.length - 1; rIdx >= 0; rIdx--) {
                var rp = ripples[rIdx];
                if (advance) {
                    rp.radius += 5.5;
                    rp.alpha *= 0.962;
                }
                if (rp.alpha < 0.02 || rp.radius > Math.max(width, height) * 0.85) {
                    ripples.splice(rIdx, 1);
                }
            }

            // Update organic graphene sheet undulation + pointer pull
            var influenceR = isAmbient ? 120 : 175;
            var influenceSq = influenceR * influenceR;

            for (var i = 0; i < nodes.length; i++) {
                var nd = nodes[i];
                var waveX = Math.cos(t + nd.phase) * (isAmbient ? 1.8 : 2.8);
                var waveY = Math.sin(t * 0.9 + nd.phase) * (isAmbient ? 1.8 : 3.2);
                var ox = nd.bx + waveX;
                var oy = nd.by + waveY;
                var energy = 0;

                if (pointer.active) {
                    var pdx = ox - pointer.x;
                    var pdy = oy - pointer.y;
                    var pd2 = pdx * pdx + pdy * pdy;
                    if (pd2 < influenceSq) {
                        var factor = 1 - Math.sqrt(pd2) / influenceR;
                        energy = Math.max(energy, factor);
                        ox += pdx * factor * 0.06;
                        oy += pdy * factor * 0.06;
                    }
                }

                for (var k = 0; k < ripples.length; k++) {
                    var rp2 = ripples[k];
                    var rdx = ox - rp2.x;
                    var rdy = oy - rp2.y;
                    var dist = Math.sqrt(rdx * rdx + rdy * rdy);
                    var ringDelta = Math.abs(dist - rp2.radius);
                    if (ringDelta < 46) {
                        energy = Math.max(energy, (1 - ringDelta / 46) * rp2.alpha);
                    }
                }

                nd.x = ox;
                nd.y = oy;
                nd.energy = energy;
            }

            // Draw graphene bonds
            var baseAlpha = isAmbient ? 0.11 : 0.17;
            ctx.lineWidth = isAmbient ? 0.9 : 1.1;
            for (var e = 0; e < edges.length; e++) {
                var a = nodes[edges[e][0]];
                var b = nodes[edges[e][1]];
                var en = Math.max(a.energy || 0, b.energy || 0);
                if (en > 0.06) {
                    ctx.strokeStyle = 'rgba(245, 201, 99, ' + Math.min(0.85, baseAlpha + en * 0.68).toFixed(3) + ')';
                    ctx.lineWidth = 1.1 + en * 1.15;
                } else {
                    ctx.strokeStyle = 'rgba(253, 230, 138, ' + baseAlpha + ')';
                    ctx.lineWidth = isAmbient ? 0.85 : 1.0;
                }
                ctx.beginPath();
                ctx.moveTo(a.x, a.y);
                ctx.lineTo(b.x, b.y);
                ctx.stroke();
            }

            // Draw carbon lattice vertices & glowing gold dopant nodes
            for (var v = 0; v < nodes.length; v++) {
                var pt = nodes[v];
                var eVal = pt.energy || 0;
                if (!pt.accent && eVal < 0.08) {
                    ctx.fillStyle = isAmbient ? 'rgba(255, 255, 255, 0.14)' : 'rgba(255, 255, 255, 0.22)';
                    ctx.beginPath();
                    ctx.arc(pt.x, pt.y, isAmbient ? 1.4 : 1.7, 0, Math.PI * 2);
                    ctx.fill();
                } else {
                    var glowR = (pt.accent ? 2.4 : 1.8) + eVal * 2.4;
                    ctx.fillStyle = 'rgba(245, 201, 99, ' + Math.min(0.95, 0.35 + eVal * 0.6).toFixed(3) + ')';
                    ctx.beginPath();
                    ctx.arc(pt.x, pt.y, glowR, 0, Math.PI * 2);
                    ctx.fill();
                }
            }

            // Draw expanding click energy ripples
            for (var rk = 0; rk < ripples.length; rk++) {
                var rr = ripples[rk];
                ctx.strokeStyle = 'rgba(245, 201, 99, ' + (rr.alpha * 0.55).toFixed(3) + ')';
                ctx.lineWidth = 1.8;
                ctx.beginPath();
                ctx.arc(rr.x, rr.y, rr.radius, 0, Math.PI * 2);
                ctx.stroke();
            }
        }

        function loop() {
            if (!document.hidden && !motionPaused) {
                drawFrame(true);
            }
            rafId = window.requestAnimationFrame(loop);
        }

        if (!isAmbient) {
            container.addEventListener('pointermove', function (ev) {
                var rect = container.getBoundingClientRect();
                pointer.x = ev.clientX - rect.left;
                pointer.y = ev.clientY - rect.top;
                pointer.active = true;
                if (motionPaused) drawFrame(false);
            });
            container.addEventListener('pointerleave', function () {
                pointer.active = false;
                if (motionPaused) drawFrame(false);
            });
            container.addEventListener('click', function (ev) {
                if (ev.target.closest('a, button')) return;
                var rect = container.getBoundingClientRect();
                ripples.push({ x: ev.clientX - rect.left, y: ev.clientY - rect.top, radius: 10, alpha: 0.95 });
                if (motionPaused) drawFrame(false);
            });
        }

        var resizeTimer = null;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                buildLattice();
                drawFrame(false);
            }, 120);
        }, { passive: true });

        buildLattice();
        drawFrame(false);
        rafId = window.requestAnimationFrame(loop);

        return {
            redraw: function () { drawFrame(false); },
            stop: function () { if (rafId) cancelAnimationFrame(rafId); }
        };
    }

    function initGrapheneHeroes() {
        var mainHeroCanvas = document.getElementById('grapheneHeroCanvas');
        var mainHero = mainHeroCanvas ? mainHeroCanvas.closest('.hero') : null;
        var mainCtrl = mainHeroCanvas && mainHero ? attachGrapheneLattice(mainHeroCanvas, mainHero, false) : null;

        document.querySelectorAll('.page-hero[data-living-hero="ambient"]').forEach(function (ph) {
            var c = ph.querySelector('canvas.graphene-canvas');
            if (!c) {
                c = document.createElement('canvas');
                c.className = 'graphene-canvas';
                c.setAttribute('aria-hidden', 'true');
                ph.insertBefore(c, ph.firstChild);
            }
            attachGrapheneLattice(c, ph, true);
        });

        var toggleBtn = document.getElementById('toggleGrapheneMotion');
        if (toggleBtn) {
            function syncBtn() {
                toggleBtn.classList.toggle('is-paused', motionPaused);
                toggleBtn.setAttribute('aria-pressed', String(motionPaused));
                var lbl = toggleBtn.querySelector('.motion-label');
                if (lbl) lbl.textContent = motionPaused ? 'Play Lattice' : 'Pause Motion';
            }
            toggleBtn.addEventListener('click', function () {
                motionPaused = !motionPaused;
                try { localStorage.setItem('icnhaem_motion_paused', motionPaused ? '1' : '0'); } catch (e) {}
                syncBtn();
                if (mainCtrl) mainCtrl.redraw();
            });
            syncBtn();
        }
    }

    /* ======================================================================
       MODULE 2: MASTER-DETAIL SCIENTIFIC SPECIMEN STAGE (FOUR PILLARS)
       ====================================================================== */
    var TRACKS = [
        {
            num: '01',
            pill: 'Track 01 · Nanomaterials',
            simLabel: '2D Graphene & MXene Lattice',
            title: 'Nanomaterials for Energy and Functional Applications',
            chips: ['Graphene & MXenes', 'Nanocomposites', 'Surface Doping'],
            bullets: [
                'Synthesis and design of nanostructured materials (nanoparticles, nanowires, nanosheets)',
                '2D materials (graphene, MXenes, TMDs, silicene) and their heterostructures',
                'Nanocomposites and hybrid nanostructures for energy applications',
                'Surface engineering, doping, and defect functionalization of materials'
            ],
            ctaText: 'Submit Abstract in Track 01'
        },
        {
            num: '02',
            pill: 'Track 02 · Hydrogen',
            simLabel: 'Electrocatalytic Water Splitting',
            title: 'Hydrogen Generation, Storage and Utilization',
            chips: ['Water Splitting', 'Metal Hydrides', 'Fuel Cells'],
            bullets: [
                'Electrocatalytic and photocatalytic water splitting for hydrogen production',
                'Metal hydrides, complex hydrides, and MOF/porous materials for hydrogen storage',
                'Hydrogen adsorption/desorption kinetics, thermodynamics and reversibility',
                'Fuel cells and hydrogen-based electrochemical energy conversion devices'
            ],
            ctaText: 'Submit Abstract in Track 02'
        },
        {
            num: '03',
            pill: 'Track 03 · Energy Storage',
            simLabel: 'Solid-State Ion Transport',
            title: 'Advanced Energy Materials and Storage Devices',
            chips: ['Li / Na / K-Ion', 'Supercapacitors', 'Solid-State'],
            bullets: [
                'Lithium-ion, sodium-ion, potassium-ion and beyond-lithium battery technologies',
                'Supercapacitors, hybrid capacitors and high-power energy storage systems',
                'Solid-state electrolyte and next-generation battery architectures',
                'Electrode materials design, interface engineering and performance optimization'
            ],
            ctaText: 'Submit Abstract in Track 03'
        },
        {
            num: '04',
            pill: 'Track 04 · Sustainable Energy',
            simLabel: 'Perovskite Solar Harvesting',
            title: 'Emerging and Sustainable Energy Technologies',
            chips: ['Photovoltaics', 'Redox Flow', 'Wearable Energy'],
            bullets: [
                'Nanomaterials for photovoltaics, thermoelectric and energy harvesting',
                'Redox flow batteries and grid-scale energy storage solutions',
                'Green synthesis routes and eco-friendly/sustainable energy materials',
                'Integration of nanomaterials in flexible, wearable and miniaturized energy devices'
            ],
            ctaText: 'Submit Abstract in Track 04'
        }
    ];

    function initSpecimenStage() {
        var stages = document.querySelectorAll('[data-specimen-stage]');
        if (!stages.length) return;

        stages.forEach(function (stage) {
            var rows = Array.prototype.slice.call(stage.querySelectorAll('.specimen-row'));
            var canvas = stage.querySelector('.specimen-sim-canvas');
            var pillEl = stage.querySelector('[data-spec-pill]');
            var simLblEl = stage.querySelector('[data-spec-sim]');
            var titleEl = stage.querySelector('[data-spec-title]');
            var chipsEl = stage.querySelector('[data-spec-chips]');
            var subgridEl = stage.querySelector('[data-spec-subgrid]');
            var ctaEl = stage.querySelector('[data-spec-cta]');
            var bodyEl = stage.querySelector('.specimen-detail-body');

            var activeIdx = 0;
            var ctx = canvas ? canvas.getContext('2d') : null;
            var cw = 0, ch = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);
            var simTime = 0;

            // Pre-seeded particles for simulations
            var bubbles = [];
            for (var b = 0; b < 34; b++) {
                bubbles.push({
                    x: Math.random(), y: Math.random(),
                    r: 2.5 + Math.random() * 5.5,
                    vy: 0.002 + Math.random() * 0.004,
                    wobble: Math.random() * Math.PI * 2,
                    paired: b % 3 === 0
                });
            }
            var ions = [];
            for (var n = 0; n < 26; n++) {
                ions.push({
                    p: Math.random(),
                    lane: 0.16 + Math.random() * 0.68,
                    speed: 0.004 + Math.random() * 0.004,
                    amp: 12 + Math.random() * 18,
                    phase: Math.random() * Math.PI * 2
                });
            }
            var photons = [];
            for (var ph = 0; ph < 18; ph++) {
                photons.push({
                    x: Math.random(),
                    progress: Math.random(),
                    speed: 0.006 + Math.random() * 0.005
                });
            }

            function sizeCanvas() {
                if (!canvas || !ctx) return;
                var box = canvas.parentElement.getBoundingClientRect();
                cw = Math.max(260, Math.floor(box.width));
                ch = Math.max(150, Math.floor(box.height));
                canvas.width = Math.floor(cw * dpr);
                canvas.height = Math.floor(ch * dpr);
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            }

            function drawTrack01() {
                // 2D Graphene + MXene hexagonal nanosheet with glowing gold nanoparticles
                var r = 24;
                var dx = r * 1.5;
                var dy = r * Math.sqrt(3);
                ctx.lineWidth = 1.1;
                for (var cx = -r; cx < cw + r * 2; cx += dx) {
                    var colIdx = Math.round(cx / dx);
                    for (var cy = -r; cy < ch + r * 2; cy += dy) {
                        var y0 = cy + (colIdx % 2 !== 0 ? dy * 0.5 : 0);
                        var wave = Math.sin(simTime * 1.3 + cx * 0.014 + y0 * 0.012) * 5;
                        ctx.strokeStyle = 'rgba(253, 230, 138, 0.24)';
                        ctx.beginPath();
                        for (var s = 0; s < 6; s++) {
                            var ang = (Math.PI / 3) * s;
                            var px = cx + Math.cos(ang) * r;
                            var py = y0 + Math.sin(ang) * r + wave;
                            if (s === 0) ctx.moveTo(px, py);
                            else ctx.lineTo(px, py);
                        }
                        ctx.closePath();
                        ctx.stroke();

                        if ((colIdx + Math.round(cy / dy)) % 3 === 0) {
                            var pulse = 0.5 + 0.5 * Math.sin(simTime * 2.4 + cx * 0.03);
                            ctx.fillStyle = 'rgba(245, 201, 99, ' + (0.35 + pulse * 0.55).toFixed(2) + ')';
                            ctx.beginPath();
                            ctx.arc(cx, y0 + wave, 2.5 + pulse * 2.2, 0, Math.PI * 2);
                            ctx.fill();
                        }
                    }
                }
            }

            function drawTrack02() {
                // Electrocatalytic Water Splitting: catalyst bed + rising luminous H2 bubbles
                var bedY = ch - 26;
                for (var x = 8; x < cw; x += 22) {
                    var h = 8 + Math.sin(x * 0.09 + simTime * 1.5) * 4;
                    ctx.fillStyle = 'rgba(212, 165, 55, 0.45)';
                    ctx.beginPath();
                    ctx.arc(x, bedY + h * 0.3, 10, Math.PI, 0);
                    ctx.fill();
                }
                for (var i = 0; i < bubbles.length; i++) {
                    var b = bubbles[i];
                    if (!motionPaused) {
                        b.y -= b.vy;
                        if (b.y < -0.1) { b.y = 1.02; b.x = Math.random(); }
                    }
                    var bx = b.x * cw + Math.sin(simTime * 2 + b.wobble) * 8;
                    var by = b.y * (ch - 20);
                    ctx.strokeStyle = 'rgba(253, 230, 138, 0.65)';
                    ctx.fillStyle = 'rgba(245, 201, 99, 0.22)';
                    ctx.lineWidth = 1.2;
                    ctx.beginPath();
                    ctx.arc(bx, by, b.r, 0, Math.PI * 2);
                    ctx.fill();
                    ctx.stroke();
                    if (b.paired) {
                        ctx.beginPath();
                        ctx.arc(bx + b.r * 1.25, by - 2, b.r * 0.78, 0, Math.PI * 2);
                        ctx.fill();
                        ctx.stroke();
                    }
                }
            }

            function drawTrack03() {
                // Solid-State Battery / Supercapacitor Ion Transport across Electrolyte Separator
                var sepX = cw * 0.5;
                // Left anode porous bars & right cathode porous bars
                for (var y = 18; y < ch - 14; y += 18) {
                    ctx.fillStyle = 'rgba(255, 255, 255, 0.12)';
                    ctx.fillRect(18, y, cw * 0.24, 9);
                    ctx.fillStyle = 'rgba(245, 201, 99, 0.16)';
                    ctx.fillRect(cw * 0.74, y, cw * 0.22, 9);
                }
                // Central solid electrolyte separator
                ctx.fillStyle = 'rgba(253, 230, 138, 0.18)';
                ctx.fillRect(sepX - 6, 12, 12, ch - 24);
                ctx.strokeStyle = 'rgba(245, 201, 99, 0.45)';
                ctx.strokeRect(sepX - 6, 12, 12, ch - 24);

                for (var i = 0; i < ions.length; i++) {
                    var io = ions[i];
                    if (!motionPaused) {
                        io.p += io.speed;
                        if (io.p > 1) io.p = 0;
                    }
                    var ix = cw * 0.18 + io.p * (cw * 0.64);
                    var iy = io.lane * ch + Math.sin(io.p * Math.PI * 2 + io.phase) * io.amp;
                    ctx.strokeStyle = 'rgba(245, 201, 99, 0.22)';
                    ctx.lineWidth = 1.2;
                    ctx.beginPath();
                    ctx.moveTo(ix - 18, iy);
                    ctx.lineTo(ix, iy);
                    ctx.stroke();

                    ctx.fillStyle = '#F5C963';
                    ctx.beginPath();
                    ctx.arc(ix, iy, 3.2, 0, Math.PI * 2);
                    ctx.fill();
                }
            }

            function drawTrack04() {
                // Flexible Perovskite Solar Harvesting Waves + Cell Grid
                var gridTop = ch * 0.52;
                ctx.strokeStyle = 'rgba(253, 230, 138, 0.24)';
                ctx.lineWidth = 1;
                for (var gx = 0; gx <= cw; gx += 34) {
                    var bend = Math.sin(gx * 0.012 + simTime) * 10;
                    ctx.beginPath();
                    ctx.moveTo(gx, gridTop + bend);
                    ctx.lineTo(gx - 24, ch + 10);
                    ctx.stroke();
                }
                for (var gy = 0; gy < 4; gy++) {
                    ctx.beginPath();
                    for (var x = 0; x <= cw; x += 20) {
                        var py = gridTop + gy * 24 + Math.sin(x * 0.012 + simTime) * 10;
                        if (x === 0) ctx.moveTo(x, py);
                        else ctx.lineTo(x, py);
                    }
                    ctx.stroke();
                }
                // Warm solar photon rays
                for (var i = 0; i < photons.length; i++) {
                    var ph = photons[i];
                    if (!motionPaused) {
                        ph.progress += ph.speed;
                        if (ph.progress > 1) { ph.progress = 0; ph.x = Math.random(); }
                    }
                    var px = ph.x * cw;
                    var py = ph.progress * (gridTop + 18);
                    ctx.strokeStyle = 'rgba(253, 230, 138, ' + (0.65 - ph.progress * 0.35).toFixed(2) + ')';
                    ctx.lineWidth = 1.8;
                    ctx.beginPath();
                    ctx.moveTo(px - 10, py - 24);
                    ctx.lineTo(px, py);
                    ctx.stroke();
                    if (ph.progress > 0.82) {
                        ctx.fillStyle = 'rgba(245, 201, 99, 0.85)';
                        ctx.beginPath();
                        ctx.arc(px, py, 4.2, 0, Math.PI * 2);
                        ctx.fill();
                    }
                }
            }

            function drawSimFrame() {
                if (!ctx) return;
                if (!document.hidden && !motionPaused) simTime += 0.022;
                ctx.clearRect(0, 0, cw, ch);
                if (activeIdx === 0) drawTrack01();
                else if (activeIdx === 1) drawTrack02();
                else if (activeIdx === 2) drawTrack03();
                else drawTrack04();
                window.requestAnimationFrame(drawSimFrame);
            }

            function renderTrack(idx) {
                activeIdx = (idx + TRACKS.length) % TRACKS.length;
                var tr = TRACKS[activeIdx];
                rows.forEach(function (r, i) {
                    var on = i === activeIdx;
                    r.classList.toggle('is-active', on);
                    r.setAttribute('aria-selected', String(on));
                });
                if (pillEl) pillEl.textContent = tr.pill;
                if (simLblEl) simLblEl.textContent = tr.simLabel;
                if (titleEl) titleEl.textContent = tr.title;
                if (chipsEl) {
                    chipsEl.innerHTML = tr.chips.map(function (c) {
                        return '<span class="specimen-chip">' + c + '</span>';
                    }).join('');
                }
                if (subgridEl) {
                    subgridEl.innerHTML = tr.bullets.map(function (b, bi) {
                        return '<div class="specimen-subcard"><span class="sub-idx">0' + (bi + 1) + '</span><span>' + b + '</span></div>';
                    }).join('');
                }
                if (ctaEl) {
                    ctaEl.innerHTML = tr.ctaText + ' <span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span>';
                }
                if (bodyEl && !prefersReduced) {
                    bodyEl.style.animation = 'none';
                    void bodyEl.offsetWidth;
                    bodyEl.style.animation = '';
                }
            }

            rows.forEach(function (row, idx) {
                row.addEventListener('click', function () { renderTrack(idx); });
                row.addEventListener('keydown', function (e) {
                    if (e.key === 'ArrowDown' || e.key === 'ArrowRight') {
                        e.preventDefault();
                        var nxt = (idx + 1) % rows.length;
                        renderTrack(nxt);
                        rows[nxt].focus();
                    } else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') {
                        e.preventDefault();
                        var prv = (idx - 1 + rows.length) % rows.length;
                        renderTrack(prv);
                        rows[prv].focus();
                    }
                });
            });

            window.addEventListener('resize', sizeCanvas, { passive: true });
            sizeCanvas();
            renderTrack(0);
            window.requestAnimationFrame(drawSimFrame);
        });
    }

    /* ======================================================================
       MODULE 3: INTERACTIVE 5-STEP JOURNEY TIMELINE
       ====================================================================== */
    function initLivingTimeline() {
        var wrap = document.querySelector('[data-living-timeline]');
        if (!wrap) return;
        var steps = Array.prototype.slice.call(wrap.querySelectorAll('.lt-step'));
        var bar = wrap.querySelector('.living-timeline-progress');
        var callout = wrap.querySelector('[data-lt-callout]');
        if (!steps.length) return;

        function activate(idx) {
            steps.forEach(function (s, i) {
                s.classList.toggle('is-active', i === idx);
                s.setAttribute('aria-pressed', String(i === idx));
            });
            if (bar) {
                var pct = steps.length > 1 ? (idx / (steps.length - 1)) * 100 : 100;
                bar.style.width = 'calc(' + pct + '% - ' + (pct === 100 ? '48px' : '0px') + ')';
            }
            if (callout) {
                var detail = steps[idx].getAttribute('data-detail') || '';
                var date = steps[idx].getAttribute('data-date') || '';
                callout.innerHTML = '<span><strong>' + date + ':</strong> ' + detail + '</span>';
            }
        }

        steps.forEach(function (step, idx) {
            step.addEventListener('click', function () { activate(idx); });
            step.addEventListener('mouseenter', function () { activate(idx); });
        });
        activate(0);
    }

    /* ======================================================================
       MODULE 4: LIVING REGISTRATION FEE CARDS (Selection + Form Auto-Sync)
       ====================================================================== */
    function initLivingFees() {
        var cards = Array.prototype.slice.call(document.querySelectorAll('.living-fee-card[data-fee-key]'));
        if (!cards.length) return;

        var feeSelect = document.getElementById('fee_category');
        var feePaid = document.getElementById('fee_paid');

        function selectCard(card, syncForm) {
            cards.forEach(function (c) {
                var active = c === card;
                c.classList.toggle('is-selected', active);
                c.setAttribute('aria-pressed', String(active));
            });
            if (syncForm && feeSelect) {
                var label = card.getAttribute('data-fee-option') || '';
                var amt = card.getAttribute('data-fee-amount') || '';
                for (var i = 0; i < feeSelect.options.length; i++) {
                    if (feeSelect.options[i].text.indexOf(label) !== -1 || feeSelect.options[i].value.indexOf(label) !== -1) {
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
                // Allow anchor buttons inside card to navigate normally
                if (e.target.closest('a')) return;
                selectCard(card, true);
                if (feeSelect) {
                    var formCard = document.getElementById('registrationForm');
                    if (formCard) formCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        // Auto-select from ?category=faculty|postdoc|phd on /registration
        if (feeSelect) {
            var qCat = (new URLSearchParams(window.location.search).get('category') || '').toLowerCase();
            if (qCat) {
                var matched = cards.find(function (c) { return (c.getAttribute('data-fee-key') || '') === qCat; });
                if (matched) {
                    setTimeout(function () { selectCard(matched, true); }, 120);
                }
            }
        }
    }

    /* ---------- Boot All Modules ---------- */
    function bootLivingUI() {
        initGrapheneHeroes();
        initSpecimenStage();
        initLivingTimeline();
        initLivingFees();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootLivingUI);
    } else {
        bootLivingUI();
    }
})();
