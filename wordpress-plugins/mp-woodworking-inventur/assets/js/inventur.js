/* Inventur Dezember – Haken werden per AJAX in WordPress gespeichert. */
(function () {
	'use strict';
	var cfg = window.mpwInventur;
	var root = document.querySelector('.mpw-inv');
	if (!cfg || !root) {
		return;
	}

	function send(data) {
		var body = new URLSearchParams(data);
		body.append('nonce', cfg.nonce);
		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) {
				return r.json();
			})
			.then(function (json) {
				if (!json || !json.success) {
					throw new Error('save failed');
				}
				return json.data;
			});
	}

	// Seite „Shop-Abgleich“: Inventur-Nummern je Produkt speichern.
	if (root.classList.contains('mpw-shop')) {
		Array.prototype.forEach.call(root.querySelectorAll('input.links'), function (field) {
			field.addEventListener('change', function () {
				field.classList.remove('ok', 'bad');
				send({ action: 'mpw_inventur_link', product: field.dataset.product, ids: field.value })
					.then(function (data) {
						field.value = data.ids;
						field.classList.add('ok');
					})
					.catch(function () {
						field.classList.add('bad');
						window.alert(cfg.error);
					});
			});
		});
		return;
	}

	// Shop-Kennzeichnung an verknüpften Positionen.
	var shopLabels = cfg.shopLabels || {};
	Object.keys(cfg.shop || {}).forEach(function (id) {
		var status = cfg.shop[id];
		Array.prototype.forEach.call(root.querySelectorAll('input[data-id="' + id + '"]'), function (b) {
			var host = b.closest('.card') ? b.parentNode : b.closest('label');
			var tag = document.createElement('i');
			tag.className = 'shop s-' + status;
			tag.textContent = shopLabels[status] || status;
			host.appendChild(tag);
		});
	});

	var s = {};
	(cfg.checked || []).forEach(function (id) {
		s[String(id)] = true;
	});

	var bx = Array.prototype.slice.call(root.querySelectorAll('input[data-id]'));
	var tot = root.querySelector('#tot');
	var header = root.querySelector('header');
	var err = null;

	function up() {
		var t = 0;
		bx.forEach(function (b) {
			b.checked = !!s[b.dataset.id];
			if (b.checked) {
				t++;
			}
			var m = root.querySelector('.mk[data-id="' + b.dataset.id + '"]');
			if (m) {
				m.classList.toggle('on', b.checked);
			}
			var c = b.closest('.card');
			if (c) {
				c.classList.toggle('on', b.checked);
			}
		});
		tot.textContent = t + ' von ' + bx.length + ' noch da';
	}

	function showError() {
		if (!err) {
			err = document.createElement('span');
			err.className = 'mpw-inv-err';
			err.setAttribute('role', 'alert');
			header.insertBefore(err, root.querySelector('#rs'));
		}
		err.textContent = cfg.error;
	}

	function save(data) {
		send(data)
			.then(function () {
				if (err) {
					err.remove();
					err = null;
				}
			})
			.catch(showError);
	}

	function set(id, on) {
		s[id] = on;
		if (!on) {
			delete s[id];
		}
		up();
		save({ action: 'mpw_inventur_toggle', id: id, checked: on ? '1' : '0' });
	}

	bx.forEach(function (b) {
		b.addEventListener('change', function () {
			set(b.dataset.id, b.checked);
		});
	});

	Array.prototype.forEach.call(root.querySelectorAll('.mk'), function (m) {
		m.addEventListener('click', function () {
			set(m.dataset.id, !s[m.dataset.id]);
		});
	});

	root.querySelector('#rs').addEventListener('click', function () {
		if (!window.confirm(cfg.confirm)) {
			return;
		}
		s = {};
		up();
		save({ action: 'mpw_inventur_reset' });
	});

	up();
})();
