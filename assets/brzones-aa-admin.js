/* BRZones Address Autocomplete: the settings page's try box. Fills the state and city as the postcode is typed. */
(function () {
	'use strict';
	var cfg = window.brzonesAaAdmin;
	var form = document.getElementById('brz-aa-try');
	if (!cfg || !form || !window.fetch) {
		return;
	}
	var $ = function (id) { return document.getElementById(id); };
	var country = $('brz-aa-country'), postcode = $('brz-aa-postcode'), status = $('brz-aa-status');
	var out = $('brz-aa-out'), state = $('brz-aa-state'), city = $('brz-aa-city');
	var json = $('brz-aa-json'), jsonBody = $('brz-aa-json-body');
	var old = $('brzones-test-result');
	var timer = 0, seq = 0, last = '';

	function say(text, kind, ms) {
		status.className = 'brz-aa-status' + (kind ? ' ' + kind : '');
		status.textContent = text;
		if (ms !== undefined) {
			var b = document.createElement('span');
			b.className = 'brz-aa-ms';
			b.textContent = ms + ' ms';
			status.appendChild(b);
		}
	}

	function stateName(cc, code, fallback) {
		var list = cfg.states && cfg.states[cc];
		if (code && list && list[code]) {
			return list[code] + ' (' + code + ')';
		}
		return fallback || code || '';
	}

	function show(d, ms) {
		jsonBody.textContent = JSON.stringify(d, null, 2);
		json.hidden = false;
		if (!d || !d.ok) {
			out.hidden = true;
			var code = d && d.code;
			say(code === 'not_found' ? cfg.t.notFound : code === 'off' ? cfg.t.off : code === 'rate_limited' ? cfg.t.busy : cfg.t.down, code === 'not_found' || code === 'rate_limited' ? 'warn' : 'err');
			return;
		}
		var st = stateName(d.country, d.state, d.stateName);
		state.value = st || cfg.t.none;
		city.innerHTML = '';
		var cities = d.cities && d.cities.length ? d.cities : [d.city];
		cities.forEach(function (c) {
			var o = document.createElement('option');
			o.value = o.textContent = c;
			if (c === d.city) {
				o.selected = true;
			}
			city.appendChild(o);
		});
		out.hidden = false;
		var line = '✓ ' + [d.city, d.stateName || d.state].filter(Boolean).join(', ');
		if (cities.length > 1) {
			line += ' · ' + cfg.t.places.replace('%d', cities.length);
		}
		say(line, 'ok', ms);
	}

	function lookup(force) {
		var cc = country.value, pc = postcode.value.trim();
		var key = cc + '|' + pc.toUpperCase();
		if (pc.length < 3 || (!force && key === last)) {
			return;
		}
		last = key;
		var mine = ++seq, t0 = performance.now();
		say(cfg.t.looking);
		fetch(cfg.url + (cfg.url.indexOf('?') < 0 ? '?' : '&') + 'country=' + encodeURIComponent(cc) + '&postcode=' + encodeURIComponent(pc), { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (d) { if (mine === seq) { show(d, Math.round(performance.now() - t0)); } })
			.catch(function () { if (mine === seq) { show(null); } });
	}

	if (old) {
		old.hidden = true;
	}
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		lookup(true);
	});
	postcode.addEventListener('input', function () {
		clearTimeout(timer);
		timer = setTimeout(function () { lookup(false); }, 450);
	});
	country.addEventListener('change', function () {
		last = '';
		lookup(false);
	});
	Array.prototype.forEach.call(form.querySelectorAll('.brz-aa-samples [data-country]'), function (b) {
		b.addEventListener('click', function () {
			country.value = b.getAttribute('data-country');
			postcode.value = b.getAttribute('data-postcode');
			lookup(true);
		});
	});
	if (postcode.value.trim()) {
		lookup(true);
	}
}());
