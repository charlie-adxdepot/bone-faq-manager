/* Bone FAQ Manager — search, category filters, single-open accordion, #hash links.
   Uses delegated listeners on document, so FAQs inserted later (e.g. Elementor
   editor preview, AJAX-loaded content, popups) work without re-initialising. */
(function () {
	'use strict';

	function normalize(str) {
		str = (str || '').toLowerCase();
		if (str.normalize) {
			str = str.normalize('NFD').replace(/[̀-ͯ]/g, '');
		}
		return str.replace(/\s+/g, ' ').trim();
	}

	function closestFaq(el) {
		return el && el.closest ? el.closest('.bfaq') : null;
	}

	function applyFilters(root) {
		var input = root.querySelector('.bfaq__search-input');
		var words = input ? normalize(input.value).split(' ').filter(Boolean) : [];
		var pill = root.querySelector('.bfaq__pill[aria-pressed="true"]');
		var cat = pill ? pill.getAttribute('data-filter') : '*';
		var shown = 0;

		Array.prototype.forEach.call(root.querySelectorAll('.bfaq__item'), function (item) {
			if (item.bfaqText === undefined) {
				item.bfaqText = normalize(item.textContent);
			}
			var cats = ' ' + (item.getAttribute('data-cats') || '') + ' ';
			var match = (cat === '*' || cats.indexOf(' ' + cat + ' ') !== -1) &&
				words.every(function (w) { return item.bfaqText.indexOf(w) !== -1; });

			item.hidden = !match;
			if (match) {
				shown++;
			}
		});

		var empty = root.querySelector('.bfaq__empty');
		if (empty) {
			empty.hidden = shown > 0;
		}
	}

	document.addEventListener('input', function (e) {
		var t = e.target;
		if (t.classList && t.classList.contains('bfaq__search-input')) {
			var root = closestFaq(t);
			if (root) {
				applyFilters(root);
			}
		}
	});

	// Stop Enter in the search box submitting a surrounding form (Elementor forms, page builders).
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('bfaq__search-input')) {
			e.preventDefault();
		}
	});

	document.addEventListener('click', function (e) {
		var pill = e.target.closest ? e.target.closest('.bfaq__pill') : null;
		if (!pill) {
			return;
		}
		var root = closestFaq(pill);
		if (!root) {
			return;
		}
		Array.prototype.forEach.call(root.querySelectorAll('.bfaq__pill'), function (p) {
			var on = p === pill;
			p.setAttribute('aria-pressed', on ? 'true' : 'false');
			p.classList.toggle('is-active', on);
		});
		applyFilters(root);
	});

	// 'toggle' doesn't bubble, so listen in the capture phase.
	document.addEventListener('toggle', function (e) {
		var item = e.target;
		if (!item.classList || !item.classList.contains('bfaq__item') || !item.open) {
			return;
		}
		var root = closestFaq(item);
		if (root && root.getAttribute('data-accordion') === 'single') {
			Array.prototype.forEach.call(root.querySelectorAll('.bfaq__item[open]'), function (other) {
				if (other !== item) {
					other.open = false;
				}
			});
		}
	}, true);

	function openFromHash() {
		var id = window.location.hash.slice(1);
		if (!id) {
			return;
		}
		var item;
		try {
			item = document.getElementById(decodeURIComponent(id));
		} catch (err) {
			return;
		}
		if (item && item.classList.contains('bfaq__item')) {
			item.hidden = false;
			item.open = true;
			item.scrollIntoView({ block: 'start' });
		}
	}

	window.addEventListener('hashchange', openFromHash);
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', openFromHash);
	} else {
		openFromHash();
	}
})();
