(function() {
	function initWirePulse() {
		var root = document.getElementById('wp-pulse-root');
		if (!root) return;

		var cfg = window.wirepulseConfig || {};
		var ajaxUrl = cfg.ajaxUrl || root.getAttribute('data-ajax-url') || window.ajaxurl || '';
		var nonce = cfg.nonce || root.getAttribute('data-nonce') || '';
		var telemetry = cfg.telemetry || {};
		var wirepulseVersion = cfg.version || root.getAttribute('data-version') || '';
		var latestBench = null;

		function parseJsonResponse(res) {
			return res.text().then(function(text) {
				try {
					return JSON.parse(text);
				} catch (e) {
					throw new Error('Unexpected response (HTTP ' + res.status + '): ' + text.slice(0, 140));
				}
			});
		}

		document.querySelectorAll('.wp-pulse-tab').forEach(function(btn) {
			btn.addEventListener('click', function() {
				document.querySelectorAll('.wp-pulse-tab').forEach(function(b) { b.classList.remove('active'); });
				document.querySelectorAll('.wp-pulse-panel').forEach(function(p) { p.classList.remove('active'); });
				btn.classList.add('active');
				var panel = document.getElementById('tab-' + btn.dataset.tab);
				if (panel) panel.classList.add('active');
			});
		});

		var jumpBench = document.getElementById('wp-pulse-jump-bench');
		if (jumpBench) {
			jumpBench.addEventListener('click', function() {
				var benchTab = document.querySelector('[data-tab="benchmark"]');
				if (benchTab) benchTab.click();
				var runBtn = document.getElementById('wp-pulse-run-bench');
				if (runBtn && !runBtn.disabled) runBtn.click();
			});
		}

		var saveOptsBtn = document.getElementById('wp-pulse-save-opts');
		if (saveOptsBtn) {
			saveOptsBtn.addEventListener('click', function() {
				var fd = new FormData();
				fd.append('action', 'wirepulse_save_settings');
				fd.append('nonce', nonce);
				fd.append('disable_cart_fragments', document.getElementById('opt-cart-frag').checked ? '1' : '0');
				fd.append('tame_heartbeat', document.getElementById('opt-heartbeat').checked ? '1' : '0');
				fd.append('disable_emojis', document.getElementById('opt-emojis').checked ? '1' : '0');
				fd.append('show_dashboard_widget', document.getElementById('opt-dash-widget').checked ? '1' : '0');
				fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
					.then(parseJsonResponse)
					.then(function(d) {
						var msg = document.getElementById('wp-pulse-opt-msg');
						if (msg) msg.textContent = d && d.success ? 'Saved cleanly.' : 'Could not save settings.';
					})
					.catch(function(err) {
						var msg = document.getElementById('wp-pulse-opt-msg');
						if (msg) msg.textContent = 'Save error: ' + (err && err.message ? err.message : 'Request failed');
					});
			});
		}

		var cleanTransBtn = document.getElementById('wp-pulse-clean-trans');
		if (cleanTransBtn) {
			cleanTransBtn.addEventListener('click', function() {
				var fd = new FormData();
				fd.append('action', 'wirepulse_clean_transients');
				fd.append('nonce', nonce);
				fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
					.then(parseJsonResponse)
					.then(function(d) {
						var count = d && d.data ? d.data.deletedRows : 0;
						var msg = document.getElementById('wp-pulse-opt-msg');
						if (msg) msg.textContent = 'Pruned ' + count + ' expired transient rows.';
					})
					.catch(function(err) {
						var msg = document.getElementById('wp-pulse-opt-msg');
						if (msg) msg.textContent = 'Cleanup error: ' + (err && err.message ? err.message : 'Request failed');
					});
			});
		}

	function escHtml(v) {
		return String(v == null ? '' : v)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}
	function polarPt(cx, cy, r, deg) {
		var rad = (deg * Math.PI) / 180;
		return { x: +(cx + r * Math.cos(rad)).toFixed(2), y: +(cy + r * Math.sin(rad)).toFixed(2) };
	}
	function arcPath(cx, cy, r, a0, a1) {
		var s = polarPt(cx, cy, r, a0), e = polarPt(cx, cy, r, a1);
		var large = Math.abs(a1 - a0) > 180 ? 1 : 0;
		return 'M ' + s.x + ' ' + s.y + ' A ' + r + ' ' + r + ' 0 ' + large + ' 1 ' + e.x + ' ' + e.y;
	}
	function renderArcHtml(cfg) {
		var cx = 130, cy = 126, r = 90;
		var pos = Math.max(4, Math.min(96, cfg.pos));
		var dot = polarPt(cx, cy, r - 11, 180 + (pos / 100) * 180);
		var ticks = '';
		var tc = cfg.gradient ? 28 : 24;
		for (var i = 0; i <= tc; i++) {
			var deg = 180 + (i / tc) * 180;
			var maj = i % 4 === 0;
			var p0 = polarPt(cx, cy, r + 6, deg);
			var p1 = polarPt(cx, cy, r + (maj ? 12 : 9), deg);
			ticks += '<line x1="'+p0.x+'" y1="'+p0.y+'" x2="'+p1.x+'" y2="'+p1.y+'" stroke="'+(maj?'rgba(255,255,255,0.28)':'rgba(255,255,255,0.12)')+'" stroke-width="'+(maj?1.25:0.9)+'" stroke-linecap="round"/>';
		}
		var tracks = cfg.gradient
			? '<defs><linearGradient id="wp-grad-'+cfg.id+'" x1="0%" y1="0%" x2="100%" y2="0%"><stop offset="0%" stop-color="#38BDF8"/><stop offset="35%" stop-color="#51C28C"/><stop offset="70%" stop-color="#F59E0B"/><stop offset="100%" stop-color="#EF4444"/></linearGradient></defs><path d="'+arcPath(cx,cy,r,180,360)+'" fill="none" stroke="url(#wp-grad-'+cfg.id+')" stroke-width="5.5" stroke-linecap="round"/>'
			: '<path d="'+arcPath(cx,cy,r,180,224)+'" fill="none" stroke="#EF4444" stroke-width="5" stroke-linecap="round"/><path d="'+arcPath(cx,cy,r,232,304)+'" fill="none" stroke="#F59E0B" stroke-width="5" stroke-linecap="round"/><path d="'+arcPath(cx,cy,r,312,360)+'" fill="none" stroke="#51C28C" stroke-width="5" stroke-linecap="round"/>';
		return ''
			+ '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">'
			+   '<span style="font-size:12px;font-weight:700;color:#E5E7EB;">'+escHtml(cfg.title)+'</span>'
			+   '<span class="wp-pulse-mono" style="border-radius:999px;border:1px solid rgba(255,255,255,0.1);background:#1C1D21;padding:2px 9px;font-size:10px;font-weight:600;color:#9CA0AC;">'+escHtml(cfg.badge)+'</span>'
			+ '</div>'
			+ '<div style="position:relative;margin:8px auto 0;max-width:260px;">'
			+   '<svg viewBox="0 0 260 144" style="width:100%;height:auto;overflow:visible;">'
			+     ticks
			+     '<path d="'+arcPath(cx,cy,r,180,360)+'" fill="none" stroke="rgba(255,255,255,0.07)" stroke-width="5" stroke-linecap="round"/>'
			+     tracks
			+     '<text x="130" y="14" text-anchor="middle" fill="#969AA6" font-family="monospace" font-size="8" font-weight="600">'+escHtml(cfg.topLabel)+'</text>'
			+     '<text x="31" y="129" text-anchor="end" fill="'+escHtml(cfg.leftColor)+'" font-family="monospace" font-size="8" font-weight="700">'+escHtml(cfg.leftLabel)+'</text>'
			+     '<text x="229" y="129" text-anchor="start" fill="'+escHtml(cfg.rightColor)+'" font-family="monospace" font-size="8" font-weight="700">'+escHtml(cfg.rightLabel)+'</text>'
			+     '<circle cx="'+dot.x+'" cy="'+dot.y+'" r="4.4" fill="#FFFFFF"/>'
			+     '<circle cx="'+dot.x+'" cy="'+dot.y+'" r="1.9" fill="#111214"/>'
			+   '</svg>'
			+   '<div style="position:absolute;left:0;right:0;bottom:8px;text-align:center;">'
			+     '<div class="wp-pulse-mono" style="font-size:28px;font-weight:800;line-height:1;color:#F5F5F7;">'+escHtml(cfg.val)+'<span style="font-size:13px;font-weight:600;color:#9CA0AC;margin-left:2px;">'+escHtml(cfg.unit)+'</span></div>'
			+     '<div class="wp-pulse-mono" style="margin-top:6px;font-size:10px;font-weight:700;letter-spacing:0.06em;color:'+escHtml(cfg.statusColor)+';">'+escHtml(cfg.status)+'</div>'
			+   '</div>'
			+ '</div>';
	}
	function renderDiscHtml(d, idx) {
		var pct = Math.max(0, Math.min(100, d.pct));
		var angle = (pct / 100) * 359.9;
		var endPt = polarPt(36, 36, 28, -90 + angle);
		var large = angle > 180 ? 1 : 0;
		var wedge = pct > 2 ? '<path d="M 36 36 L 36 8 A 28 28 0 '+large+' 1 '+endPt.x+' '+endPt.y+' Z" fill="'+d.color+'" opacity="0.92"/>' : '';
		return ''
			+ '<div>'
			+   '<svg width="64" height="64" viewBox="0 0 72 72" style="margin:0 auto;display:block;">'
			+     '<defs><pattern id="hatch-'+idx+'" width="4" height="4" patternTransform="rotate(45)" patternUnits="userSpaceOnUse"><line x1="0" y1="0" x2="0" y2="4" stroke="rgba(255,255,255,0.14)" stroke-width="1.2"/></pattern></defs>'
			+     '<circle cx="36" cy="36" r="28" fill="#1C1D21" stroke="rgba(255,255,255,0.12)" stroke-width="1.2"/>'
			+     '<circle cx="36" cy="36" r="27" fill="url(#hatch-'+idx+')"/>'
			+     wedge
			+     '<circle cx="36" cy="36" r="5" fill="#111214"/>'
			+   '</svg>'
			+   '<div class="wp-pulse-mono" style="margin-top:10px;font-size:10px;font-weight:700;letter-spacing:0.08em;color:#9CA0AC;">'+escHtml(d.label)+'</div>'
			+   '<div class="wp-pulse-mono" style="margin-top:4px;font-size:15px;font-weight:800;color:'+escHtml(d.color)+';">'+escHtml(d.val)+'</div>'
			+   '<div style="margin-top:2px;font-size:11px;color:#7E828E;">'+escHtml(d.sub)+'</div>'
			+ '</div>';
	}
	function renderLeds(elId, count, color) {
		var html = '';
		var lit = Math.max(1, Math.min(28, count));
		for (var i = 0; i < 28; i++) {
			html += '<span class="wp-pulse-led" style="'+(i < lit ? 'background:'+color+';box-shadow:0 0 6px '+color+'55;' : '')+'"></span>';
		}
		document.getElementById(elId).innerHTML = html;
	}

	var runBenchBtn = document.getElementById('wp-pulse-run-bench');
	if (runBenchBtn) {
		runBenchBtn.addEventListener('click', function() {
			var btn = this;
			var errEl = document.getElementById('wp-pulse-bench-error');
			if (errEl) {
				errEl.style.display = 'none';
				errEl.textContent = '';
			}
			if (!ajaxUrl) {
				if (errEl) {
					errEl.textContent = 'Benchmark error: WordPress admin-ajax.php URL is missing. Please reload the page.';
					errEl.style.display = 'block';
				}
				return;
			}
			btn.disabled = true;
			btn.textContent = 'Benchmarking...';
			var fd = new FormData();
			fd.append('action', 'wirepulse_run_benchmark');
			fd.append('nonce', nonce);
			fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(parseJsonResponse)
				.then(function(d) {
					btn.disabled = false;
					btn.textContent = 'Re-Run Host Benchmark';
					if (!d || !d.success || !d.data) {
						if (errEl) {
							var errMsg = (d && d.data && d.data.message) ? d.data.message : 'Benchmark request failed (invalid nonce or server error). Please reload and try again.';
							errEl.textContent = 'Benchmark error: ' + errMsg;
							errEl.style.display = 'block';
						}
						return;
					}
					latestBench = {
						wireScore: Number(d.data.wireScore) || 0,
						cpuMs: Number(d.data.cpuMs) || 0,
						dbMs: Number(d.data.dbMs) || 0,
						ioMs: Number(d.data.ioMs) || 0,
						ttfbMs: Number(d.data.ttfbMs) || 0
					};
					var b = latestBench;
					var grade = String(d.data.grade || (b.wireScore >= 90 ? 'A+' : b.wireScore >= 80 ? 'A' : b.wireScore >= 68 ? 'B' : b.wireScore >= 50 ? 'C' : 'F'));
					var scoreColor = b.wireScore >= 80 ? '#51C28C' : b.wireScore >= 50 ? '#F59E0B' : '#EF4444';
					var scoreStatus = String(d.data.statusText || (b.wireScore >= 90 ? 'OPTIMAL HARDWARE' : b.wireScore >= 80 ? 'STRONG PERFORMANCE' : b.wireScore >= 68 ? 'MODERATE OVERHEAD' : b.wireScore >= 50 ? 'NEEDS OPTIMIZATION' : 'BOTTLENECKS FOUND'));
					var ttfbColor = b.ttfbMs <= 450 ? '#51C28C' : b.ttfbMs <= 900 ? '#F59E0B' : '#EF4444';

					document.getElementById('wp-pulse-bench-results').style.display = 'block';
					document.getElementById('bench-top-pill').textContent = 'Grade ' + grade + ' · ' + b.wireScore + '/100';

					document.getElementById('bench-arc-score').innerHTML = renderArcHtml({
						id: 'score', title: 'WireScore Health', badge: 'Grade ' + grade,
						pos: b.wireScore, gradient: false,
						topLabel: 'FAIR', leftLabel: 'POOR', rightLabel: 'GREAT',
						leftColor: '#EF4444', rightColor: '#51C28C',
						val: b.wireScore, unit: '/100',
						status: scoreStatus,
						statusColor: scoreColor
					});

					var ttfbPos = Math.max(6, Math.min(96, Math.round((b.ttfbMs / 1000) * 100)));
					document.getElementById('bench-arc-ttfb').innerHTML = renderArcHtml({
						id: 'ttfb', title: 'Origin Uncached TTFB', badge: 'Hostwire NVMe: 709ms p50',
						pos: ttfbPos, gradient: true,
						topLabel: '400MS', leftLabel: 'FAST', rightLabel: 'SLOW',
						leftColor: '#38BDF8', rightColor: '#EF4444',
						val: b.ttfbMs, unit: 'ms',
						status: b.ttfbMs <= 350 ? 'FAST RESPONSE' : b.ttfbMs <= 800 ? 'MODERATE LATENCY' : 'CRITICAL LATENCY',
						statusColor: ttfbColor
					});

					var discs = [
						{ label: 'PHP CPU', val: b.cpuMs + ' ms', sub: '180k math ops', pct: Math.max(15, Math.min(98, 100 - b.cpuMs)), color: b.cpuMs <= 25 ? '#51C28C' : b.cpuMs <= 60 ? '#F59E0B' : '#EF4444' },
						{ label: 'MARIADB SQL', val: b.dbMs + ' ms', sub: '100 queries', pct: Math.max(15, Math.min(98, 100 - (b.dbMs * 0.7))), color: b.dbMs <= 35 ? '#51C28C' : b.dbMs <= 80 ? '#F59E0B' : '#EF4444' },
						{ label: 'NVME DISK I/O', val: b.ioMs + ' ms', sub: '2 MB write/read', pct: Math.max(15, Math.min(98, 100 - b.ioMs)), color: b.ioMs <= 20 ? '#51C28C' : b.ioMs <= 55 ? '#F59E0B' : '#EF4444' },
						{ label: 'OBJECT CACHE', val: telemetry.objectCache ? 'Active' : 'Off', sub: telemetry.objectCache ? 'Redis 7 socket' : 'Uncached DB', pct: telemetry.objectCache ? 96 : 0, color: telemetry.objectCache ? '#51C28C' : '#EF4444' }
					];
					document.getElementById('bench-discs').innerHTML = discs.map(renderDiscHtml).join('');

					var refMs = b.ttfbMs <= 700 ? 1450 : 709;
					var refLabel = b.ttfbMs <= 700 ? 'Typical Shared Host Baseline (Est.)' : 'Hostwire NVMe Baseline (p50)';
					var refColor = b.ttfbMs <= 700 ? '#F59E0B' : '#51C28C';
					var maxMs = Math.max(b.ttfbMs, refMs, 500);
					document.getElementById('bench-led-live-val').textContent = b.ttfbMs + ' ms';
					document.getElementById('bench-led-live-val').style.color = ttfbColor;
					document.getElementById('bench-led-ref-label').textContent = refLabel;
					document.getElementById('bench-led-ref-val').textContent = refMs + ' ms';
					document.getElementById('bench-led-ref-val').style.color = refColor;
					renderLeds('bench-led-live', Math.round((b.ttfbMs / maxMs) * 28), ttfbColor);
					renderLeds('bench-led-ref', Math.round((refMs / maxMs) * 28), refColor);
				})
				.catch(function(err) {
					btn.disabled = false;
					btn.textContent = 'Run 15s Host Benchmark';
					if (errEl) {
						errEl.textContent = 'Benchmark error: ' + (err && err.message ? err.message : 'Network request failed.');
						errEl.style.display = 'block';
					}
				});
		});
	}

	// Viral 1-Click Shareable 1200x630 PNG Telemetry Scorecard (2-Panel Hardware Layout)
	function drawRoundedRect(ctx, x, y, w, h, r) {
		ctx.beginPath();
		ctx.moveTo(x + r, y);
		ctx.lineTo(x + w - r, y);
		ctx.quadraticCurveTo(x + w, y, x + w, y + r);
		ctx.lineTo(x + w, y + h - r);
		ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
		ctx.lineTo(x + r, y + h);
		ctx.quadraticCurveTo(x, y + h, x, y + h - r);
		ctx.lineTo(x, y + r);
		ctx.quadraticCurveTo(x, y, x + r, y);
		ctx.closePath();
	}

	var exportPngBtn = document.getElementById('wp-pulse-export-png');
	if (exportPngBtn) exportPngBtn.addEventListener('click', function() {
		var c = document.createElement('canvas');
		c.width = 1200; c.height = 630;
		var ctx = c.getContext('2d');

		// Compute score, grade & tones
		var liveScore = Number(cfg.liveScore || 0);
		var score = latestBench ? latestBench.wireScore : liveScore;
		var grade = score >= 90 ? 'A+' : score >= 80 ? 'A' : score >= 65 ? 'B' : score >= 50 ? 'C' : 'F';
		var scoreColor = score >= 80 ? '#51C28C' : (score >= 60 ? '#F59E0B' : '#EF4444');
		var statusLabel = score >= 85 ? 'OPTIMAL HARDWARE' : (score >= 60 ? 'MODERATE OVERHEAD' : 'BOTTLENECKS FOUND');
		var ttfbMs = latestBench ? latestBench.ttfbMs : (telemetry.ttfbMs || 0);
		var ttfbColor = ttfbMs <= 450 ? '#51C28C' : (ttfbMs <= 900 ? '#F59E0B' : '#EF4444');

		// 1. Base obsidian canvas + subtle 40px hardware grid + ambient tone glow
		ctx.fillStyle = '#111214';
		ctx.fillRect(0, 0, 1200, 630);

		ctx.strokeStyle = 'rgba(255, 255, 255, 0.025)';
		ctx.lineWidth = 1;
		for (var gx = 40; gx < 1200; gx += 40) {
			ctx.beginPath(); ctx.moveTo(gx, 0); ctx.lineTo(gx, 630); ctx.stroke();
		}
		for (var gy = 40; gy < 630; gy += 40) {
			ctx.beginPath(); ctx.moveTo(0, gy); ctx.lineTo(1200, gy); ctx.stroke();
		}

		var glow = ctx.createRadialGradient(1080, 95, 10, 1080, 95, 360);
		glow.addColorStop(0, score >= 80 ? 'rgba(48, 209, 88, 0.22)' : (score >= 60 ? 'rgba(245, 158, 11, 0.22)' : 'rgba(239, 68, 68, 0.22)'));
		glow.addColorStop(1, 'rgba(17, 18, 20, 0)');
		ctx.fillStyle = glow;
		ctx.fillRect(0, 0, 1200, 630);

		// Top 6px brand accent bar
		var grad = ctx.createLinearGradient(0, 0, 1200, 0);
		grad.addColorStop(0, '#2B825B'); grad.addColorStop(0.5, '#30D158'); grad.addColorStop(1, '#38BDF8');
		ctx.fillStyle = grad;
		ctx.fillRect(0, 0, 1200, 6);

		// 2. Top Header: Eyebrow pill + Domain + Stack Chips + Glowing Grade Shield
		drawRoundedRect(ctx, 56, 36, 314, 28, 14);
		ctx.fillStyle = 'rgba(48, 209, 88, 0.12)'; ctx.fill();
		ctx.strokeStyle = 'rgba(48, 209, 88, 0.34)'; ctx.lineWidth = 1; ctx.stroke();
		ctx.beginPath(); ctx.arc(72, 50, 4, 0, Math.PI * 2); ctx.fillStyle = '#51C28C'; ctx.fill();
		ctx.fillStyle = '#51C28C';
		ctx.font = '700 12px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillText('WIREPULSE HARDWARE TELEMETRY', 84, 54);

		ctx.fillStyle = '#F5F5F7';
		ctx.font = '800 38px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText(telemetry.siteHost || 'WordPress Store', 56, 108);

		// Stack pills
		var chips = [
			{ txt: 'PHP ' + telemetry.phpVersion, bg: '#1C1D21', bd: 'rgba(255,255,255,0.12)', fg: '#D1D4DC' },
			{ txt: telemetry.wooActive ? 'WooCommerce' : 'WordPress', bg: 'rgba(56,189,248,0.12)', bd: 'rgba(56,189,248,0.32)', fg: '#7DD3FC' },
			{ txt: telemetry.activePlugins + ' Plugins', bg: '#1C1D21', bd: 'rgba(255,255,255,0.12)', fg: '#9CA0AC' }
		];
		var cxChip = 56;
		ctx.font = '600 12px ui-monospace, SFMono-Regular, Menlo, monospace';
		chips.forEach(function(ch) {
			var cw = ctx.measureText(ch.txt).width + 20;
			drawRoundedRect(ctx, cxChip, 122, cw, 24, 5);
			ctx.fillStyle = ch.bg; ctx.fill();
			ctx.strokeStyle = ch.bd; ctx.lineWidth = 1; ctx.stroke();
			ctx.fillStyle = ch.fg;
			ctx.fillText(ch.txt, cxChip + 10, 138);
			cxChip += cw + 8;
		});

		// Glowing Vector Grade Shield (top-right)
		var sx = 1054, sy = 36, sw = 90, sh = 104;
		ctx.save();
		ctx.shadowColor = scoreColor;
		ctx.shadowBlur = 24;
		ctx.beginPath();
		ctx.moveTo(sx + 10, sy);
		ctx.lineTo(sx + sw - 10, sy);
		ctx.quadraticCurveTo(sx + sw, sy, sx + sw, sy + 10);
		ctx.lineTo(sx + sw, sy + 64);
		ctx.bezierCurveTo(sx + sw, sy + 82, sx + sw * 0.65, sy + 94, sx + sw / 2, sy + sh);
		ctx.bezierCurveTo(sx + sw * 0.35, sy + 94, sx, sy + 82, sx, sy + 64);
		ctx.lineTo(sx, sy + 10);
		ctx.quadraticCurveTo(sx, sy, sx + 10, sy);
		ctx.closePath();
		ctx.fillStyle = score >= 80 ? 'rgba(48, 209, 88, 0.22)' : (score >= 60 ? 'rgba(245, 158, 11, 0.22)' : 'rgba(239, 68, 68, 0.24)');
		ctx.fill();
		ctx.strokeStyle = scoreColor;
		ctx.lineWidth = 2.5;
		ctx.stroke();
		ctx.restore();

		ctx.textAlign = 'center';
		ctx.fillStyle = '#F5F5F7';
		ctx.font = '900 38px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText(grade, sx + sw / 2, sy + 52);
		ctx.fillStyle = '#D1D4DC';
		ctx.font = '700 14px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillText(score + '/100', sx + sw / 2, sy + 76);
		ctx.textAlign = 'left';

		// 3. Outer Telemetry Instrument Card
		drawRoundedRect(ctx, 56, 168, 1088, 372, 12);
		ctx.fillStyle = '#18191E'; ctx.fill();
		ctx.strokeStyle = 'rgba(255, 255, 255, 0.1)'; ctx.lineWidth = 1.5; ctx.stroke();

		// Left Panel: Segmented ArcGauge + Overall WireScore
		drawRoundedRect(ctx, 78, 190, 488, 328, 10);
		ctx.fillStyle = '#141519'; ctx.fill();
		ctx.strokeStyle = 'rgba(255, 255, 255, 0.08)'; ctx.lineWidth = 1; ctx.stroke();

		ctx.fillStyle = '#E5E7EB';
		ctx.font = '700 14px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText('WireScore Health', 102, 222);

		drawRoundedRect(ctx, 456, 204, 88, 24, 12);
		ctx.fillStyle = '#1C1D21'; ctx.fill();
		ctx.strokeStyle = 'rgba(255,255,255,0.1)'; ctx.lineWidth = 1; ctx.stroke();
		ctx.textAlign = 'center';
		ctx.fillStyle = '#9CA0AC';
		ctx.font = '700 11px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillText('Grade ' + grade, 500, 220);

		// Draw 180° Segmented ArcGauge on canvas
		var gcx = 322, gcy = 408, gr = 148;
		for (var ti = 0; ti <= 24; ti++) {
			var tRad = Math.PI + (ti / 24) * Math.PI;
			var maj = ti % 4 === 0;
			ctx.beginPath();
			ctx.moveTo(gcx + Math.cos(tRad) * (gr + 10), gcy + Math.sin(tRad) * (gr + 10));
			ctx.lineTo(gcx + Math.cos(tRad) * (gr + (maj ? 20 : 15)), gcy + Math.sin(tRad) * (gr + (maj ? 20 : 15)));
			ctx.strokeStyle = maj ? 'rgba(255,255,255,0.3)' : 'rgba(255,255,255,0.12)';
			ctx.lineWidth = maj ? 2 : 1.3;
			ctx.lineCap = 'round';
			ctx.stroke();
		}
		// Track segments: Red, Amber, Emerald
		var segs = [
			{ a0: 180, a1: 224, col: '#EF4444' },
			{ a0: 232, a1: 304, col: '#F59E0B' },
			{ a0: 312, a1: 360, col: '#51C28C' }
		];
		segs.forEach(function(sg) {
			ctx.beginPath();
			ctx.arc(gcx, gcy, gr, (sg.a0 * Math.PI) / 180, (sg.a1 * Math.PI) / 180);
			ctx.strokeStyle = sg.col;
			ctx.lineWidth = 8;
			ctx.lineCap = 'round';
			ctx.stroke();
		});
		// Indicator dot
		var dRad = ((180 + (Math.max(4, Math.min(96, score)) / 100) * 180) * Math.PI) / 180;
		var dx = gcx + Math.cos(dRad) * (gr - 18), dy = gcy + Math.sin(dRad) * (gr - 18);
		ctx.save();
		ctx.shadowColor = '#FFFFFF'; ctx.shadowBlur = 12;
		ctx.beginPath(); ctx.arc(dx, dy, 7, 0, Math.PI * 2); ctx.fillStyle = '#FFFFFF'; ctx.fill();
		ctx.restore();
		ctx.beginPath(); ctx.arc(dx, dy, 3, 0, Math.PI * 2); ctx.fillStyle = '#111214'; ctx.fill();

		// Arc labels
		ctx.font = '700 10px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillStyle = '#EF4444'; ctx.textAlign = 'right'; ctx.fillText('POOR', gcx - gr - 14, gcy + 4);
		ctx.fillStyle = '#51C28C'; ctx.textAlign = 'left'; ctx.fillText('GREAT', gcx + gr + 14, gcy + 4);
		ctx.fillStyle = '#9CA0AC'; ctx.textAlign = 'center'; ctx.fillText('FAIR', gcx, gcy - gr - 24);

		// Giant centered score readout inside arc
		var sTxt = String(score);
		ctx.font = '900 62px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		var sW = ctx.measureText(sTxt).width;
		ctx.font = '600 20px ui-monospace, SFMono-Regular, Menlo, monospace';
		var dW = ctx.measureText('/100').width;
		var sx0 = gcx - (sW + dW) / 2;
		ctx.textAlign = 'left';
		ctx.fillStyle = '#F5F5F7';
		ctx.font = '900 62px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText(sTxt, sx0, gcy - 8);
		ctx.fillStyle = '#7E828E';
		ctx.font = '600 20px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillText('/100', sx0 + sW + 2, gcy - 12);

		ctx.textAlign = 'center';
		ctx.fillStyle = scoreColor;
		ctx.font = '700 13px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillText(statusLabel, gcx, gcy + 26);
		ctx.fillStyle = '#7E828E';
		ctx.font = '500 12px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillText('Measured live inside wp-admin', gcx, 488);
		ctx.textAlign = 'left';

		// Right Panel: 4 Telemetry Rows + 28-Segment LED Latency Comparison
		drawRoundedRect(ctx, 588, 190, 534, 328, 10);
		ctx.fillStyle = '#141519'; ctx.fill();
		ctx.strokeStyle = 'rgba(255, 255, 255, 0.08)'; ctx.lineWidth = 1; ctx.stroke();

		var rows = latestBench ? [
			{ label: 'PHP CPU (180k ops)', val: latestBench.cpuMs + ' ms', col: '#F5F5F7' },
			{ label: 'MariaDB (100 queries)', val: latestBench.dbMs + ' ms', col: '#F5F5F7' },
			{ label: 'Disk I/O (2 MB R/W)', val: latestBench.ioMs + ' ms', col: '#F5F5F7' },
			{ label: 'Uncached Loopback TTFB', val: latestBench.ttfbMs + ' ms', col: ttfbColor }
		] : [
			{ label: 'Uncached PHP TTFB', val: (ttfbMs ? ttfbMs + ' ms' : 'N/A'), col: ttfbColor },
			{ label: 'Object Cache (Redis)', val: telemetry.objectCache ? 'Active' : 'Missing', col: telemetry.objectCache ? '#51C28C' : '#F59E0B' },
			{ label: 'wp_options Autoload', val: telemetry.autoloadKb + ' KB', col: telemetry.autoloadKb < 800 ? '#51C28C' : '#F59E0B' },
			{ label: 'PHP OPcache', val: telemetry.opcacheOn ? (telemetry.jitOn ? 'ON (JIT)' : 'ON') : 'OFF', col: telemetry.opcacheOn ? '#51C28C' : '#EF4444' }
		];

		rows.forEach(function(row, idx) {
			var ry = 230 + idx * 52;
			if (idx > 0) {
				ctx.beginPath(); ctx.moveTo(614, ry - 28); ctx.lineTo(1096, ry - 28);
				ctx.strokeStyle = 'rgba(255, 255, 255, 0.07)'; ctx.lineWidth = 1; ctx.stroke();
			}
			ctx.beginPath(); ctx.arc(622, ry - 5, 4.5, 0, Math.PI * 2);
			ctx.fillStyle = '#30D158'; ctx.fill();
			ctx.fillStyle = '#9CA0AC';
			ctx.font = '500 15px ui-monospace, SFMono-Regular, Menlo, monospace';
			ctx.fillText(row.label, 640, ry);
			ctx.textAlign = 'right';
			ctx.fillStyle = row.col;
			ctx.font = '700 16px ui-monospace, SFMono-Regular, Menlo, monospace';
			ctx.fillText(row.val, 1096, ry);
			ctx.textAlign = 'left';
		});

		// 28-Segment LED Latency Comparison Bar inside bottom of right card
		drawRoundedRect(ctx, 610, 412, 490, 88, 8);
		ctx.fillStyle = '#111214'; ctx.fill();
		ctx.strokeStyle = 'rgba(255,255,255,0.06)'; ctx.lineWidth = 1; ctx.stroke();

		var refMs = ttfbMs <= 709 ? 1450 : 709;
		var refLabel = ttfbMs <= 709 ? 'Shared Host Avg (Est.)' : 'Hostwire NVMe Baseline';
		var refCol = ttfbMs <= 709 ? '#F59E0B' : '#51C28C';
		var maxLedMs = Math.max(ttfbMs || 150, refMs, 500);
		var liveLit = Math.max(2, Math.min(28, Math.round(((ttfbMs || 150) / maxLedMs) * 28)));
		var refLit = Math.max(2, Math.min(28, Math.round((refMs / maxLedMs) * 28)));

		function drawLedStrip(yLabel, label, valTxt, lit, col) {
			ctx.font = '600 11px ui-monospace, SFMono-Regular, Menlo, monospace';
			ctx.fillStyle = '#D1D4DC'; ctx.textAlign = 'left'; ctx.fillText(label, 626, yLabel);
			ctx.fillStyle = col; ctx.textAlign = 'right'; ctx.fillText(valTxt, 1084, yLabel);
			ctx.textAlign = 'left';
			var segW = 12, gap = 4.4;
			for (var li = 0; li < 28; li++) {
				drawRoundedRect(ctx, 626 + li * (segW + gap), yLabel + 6, segW, 6, 3);
				ctx.fillStyle = li < lit ? col : 'rgba(255,255,255,0.08)';
				ctx.fill();
			}
		}
		drawLedStrip(434, (telemetry.siteHost || 'Live Store') + ' (Live)', (ttfbMs || '--') + ' ms', liveLit, ttfbColor);
		drawLedStrip(474, refLabel, '~' + refMs + ' ms', refLit, refCol);

		// 4. Footer Branding Bar
		ctx.fillStyle = '#51C28C';
		ctx.font = '600 15px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillText('Measured free with WirePulse  ·  hostwire.com/tools/wirepulse', 56, 586);

		ctx.textAlign = 'right';
		ctx.fillStyle = '#7E828E';
		ctx.font = '600 14px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.fillText('WirePulse v' + wirepulseVersion, 1144, 586);

		var a = document.createElement('a');
		a.download = 'wirepulse-' + (telemetry.siteHost || 'site') + '.png';
		a.href = c.toDataURL('image/png');
		a.click();
	});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initWirePulse);
	} else {
		initWirePulse();
	}
})();
