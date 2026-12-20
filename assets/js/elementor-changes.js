/* global window, document, jQuery, elementor, $e */
/**
 * Panel „Zmiany w oryginale” w edytorze Elementora (tłumaczenia stron z buildera).
 *
 * Po otwarciu edytora modal z listą zmienionych pól (markup z
 * templates/admin/partials/changes-modal.php) otwiera się sam; potem otwiera go
 * stały przycisk w rogu podglądu i przycisk w Ustawieniach strony.
 * Tłumaczenie idzie przez window.tapLangRunTranslation, a potem edytor się
 * przeładowuje — dane Elementora w pamięci edytora są po tłumaczeniu nieaktualne
 * i zapis nadpisałby świeże teksty.
 */
(function (window, document, $) {
	'use strict';

	var config = window.tapLangElementor;
	if (!config) {
		return;
	}

	var i18n  = config.i18n || {};
	var state = { keys: (config.keys || []).slice(), busy: false, remaining: [] };

	function root() {
		return document.querySelector('.taplang-elementor-changes');
	}

	function modal() {
		var el = root();
		return el ? el.querySelector('.taplang-modal') : null;
	}

	function find(selector) {
		var el = modal();
		return el ? el.querySelector(selector) : null;
	}

	function escapeHtml(text) {
		var div = document.createElement('div');
		div.textContent = text;
		return div.innerHTML;
	}

	function formatCount(template, done, total) {
		return String(template).replace('%1$d', done).replace('%2$d', total);
	}

	function toast(message, buttons) {
		if (window.elementor && elementor.notifications && typeof elementor.notifications.showToast === 'function') {
			elementor.notifications.showToast({ message: escapeHtml(message), buttons: buttons || [] });
		}
	}

	/** Klucz zamknięcia w tej sesji przeglądarki — ta sama lista zmian nie otwiera się ponownie po przeładowaniu. */
	function dismissKey() {
		return 'taplang-changes-dismissed-' + config.postId;
	}

	function wasDismissed() {
		try {
			return window.sessionStorage.getItem(dismissKey()) === state.keys.join('|');
		} catch (err) {
			return false;
		}
	}

	function rememberDismissed() {
		try {
			window.sessionStorage.setItem(dismissKey(), state.keys.join('|'));
		} catch (err) {
			// Brak dostępu do sessionStorage — okno otworzy się po prostu przy następnym wejściu.
		}
	}

	/**
	 * Stały przycisk w rogu podglądu, dopóki zmiany czekają. Toast Elementora się
	 * do tego nie nadaje: jest jeden na cały edytor (nadpisuje go np. komunikat
	 * o autozapisie) i znika po 10 s.
	 */
	function renderBadge() {
		var badge = document.querySelector('.taplang-el-badge');
		if (!state.keys.length) {
			if (badge) {
				badge.parentNode.removeChild(badge);
			}
			return;
		}
		if (badge) {
			return;
		}
		badge = document.createElement('button');
		badge.type      = 'button';
		badge.className = 'taplang-el-badge taplang-el-open-changes';
		badge.title     = i18n.toast;
		var icon = document.createElement('span');
		icon.className = 'dashicons dashicons-translation';
		icon.setAttribute('aria-hidden', 'true');
		badge.appendChild(icon);
		badge.appendChild(document.createTextNode(' ' + i18n.badge));
		document.body.appendChild(badge);
	}

	function openModal() {
		var el = modal();
		if (!el || !state.keys.length) {
			return;
		}
		el.hidden = false;
		document.body.classList.add('taplang-modal-open');
	}

	function closeModal() {
		var el = modal();
		if (!el || state.busy) {
			return;
		}
		if (state.keys.length) {
			rememberDismissed();
		}
		el.hidden = true;
		document.body.classList.remove('taplang-modal-open');
	}

	function items() {
		var el = modal();
		return el ? Array.prototype.slice.call(el.querySelectorAll('.taplang-changes__item')) : [];
	}

	function selectedKeys() {
		return items()
			.filter(function (item) { return item.querySelector('.taplang-changes__checkbox').checked; })
			.map(function (item) { return item.getAttribute('data-field-key'); });
	}

	function setStatus(key, status) {
		items().forEach(function (item) {
			if (item.getAttribute('data-field-key') !== key) {
				return;
			}
			var icon = 'ok' === status ? 'yes-alt' : ('error' === status ? 'dismiss' : 'clock');
			item.querySelector('.taplang-changes__status').className =
				'taplang-changes__status dashicons dashicons-' + icon + ' taplang-changes__status--' + status;
		});
	}

	function setBusy(busy) {
		state.busy = busy;
		var el = modal();
		if (!el) {
			return;
		}
		Array.prototype.forEach.call(el.querySelectorAll('.taplang-modal__footer button, .taplang-changes__checkbox'), function (control) {
			control.disabled = busy;
		});
	}

	function showProgress(done, total) {
		var box  = find('.taplang-progress');
		var bar  = find('.taplang-progress__bar');
		var text = find('.taplang-progress__text');
		if (!box) {
			return;
		}
		box.hidden = false;
		bar.max    = total;
		bar.value  = done;
		text.textContent = formatCount(i18n.translatingCount, done, total);
	}

	function showResult(message) {
		var result = find('.taplang-progress__result');
		if (result) {
			result.hidden      = false;
			result.textContent = message;
		}
	}

	function sleep(ms) {
		return new Promise(function (resolve) { window.setTimeout(resolve, ms); });
	}

	/** Czy serwer odpowiada — Local na Windows potrafi na kilka sekund zwracać 502 przy restarcie PHP. */
	function serverAlive() {
		return window.fetch(config.restUrl, { credentials: 'same-origin', cache: 'no-store' })
			.then(function (res) { return res.ok; })
			.catch(function () { return false; });
	}

	/** Pełne przeładowanie — dopiero gdy serwer odpowiada, inaczej Elementor nie wczyta swoich skryptów. */
	function reloadEditor() {
		try {
			$e.internal('document/save/set-is-modified', { status: false });
		} catch (err) {
			// Starsze API edytora — w najgorszym razie przeglądarka zapyta o opuszczenie strony.
		}

		var attempt = function (left) {
			return serverAlive().then(function (ok) {
				if (ok || left <= 0) {
					window.location.reload();
					return;
				}
				return sleep(3000).then(function () { return attempt(left - 1); });
			});
		};
		attempt(10);
	}

	/**
	 * Wczytuje dokument od nowa bez przeładowania całej strony — jedno żądanie zamiast
	 * kilkudziesięciu (skrypty, style, REST Elementora), więc chwilowe 502 serwera nie
	 * zostawia edytora na wiecznym ekranie ładowania. Tryb `autosave`, bo zmiany są już
	 * zapisane: bez trybu szkic pokazałby pytanie, a `discard` kasuje autozapis i cofa historię.
	 * Przy błędzie ponawiamy, a w ostateczności przeładowujemy stronę.
	 */
	function refreshEditor() {
		var id    = elementor.documents.getCurrentId();
		var tries = 0;

		var attempt = function () {
			tries++;
			try {
				$e.internal('document/save/set-is-modified', { status: false });
				elementor.documents.invalidateCache(id);
			} catch (err) {
				// Brak tego API = od razu pełne przeładowanie poniżej.
			}

			return Promise.resolve($e.run('editor/documents/switch', { id: id, mode: 'autosave', shouldScroll: false, shouldNavigateToDefaultRoute: false }))
				.catch(function (err) {
					window.console.warn('[TapLang] document refresh failed, retrying', err);
					if (tries >= 3) {
						throw err;
					}
					return sleep(3000).then(attempt);
				});
		};

		return attempt().catch(function () {
			reloadEditor();
			return Promise.reject(new Error('reload'));
		});
	}

	/** Po tłumaczeniu: przetłumaczone pola schodzą z listy, plakietka i podsumowanie się aktualizują. */
	function forgetKeys(keys) {
		state.keys = state.keys.filter(function (key) { return keys.indexOf(key) === -1; });
		items().forEach(function (item) {
			if (keys.indexOf(item.getAttribute('data-field-key')) !== -1) {
				item.parentNode.removeChild(item);
			}
		});
		var badge = document.querySelector('.taplang-el-badge');
		if (badge) {
			badge.parentNode.removeChild(badge);
		}
		renderBadge();
		renderSummary();
	}

	/**
	 * Niezapisane zmiany w edytorze trzeba zapisać przed tłumaczeniem — po nim edytor
	 * się przeładowuje. `update`, a nie `default`: ten drugi opublikowałby szkic.
	 * Zapis nie czyści listy zmian (filtr taplang_sync_translation_on_save).
	 */
	function saveIfChanged() {
		if (window.elementor && elementor.saver && typeof elementor.saver.isEditorChanged === 'function' && elementor.saver.isEditorChanged()) {
			return Promise.resolve($e.run('document/save/update'));
		}
		return Promise.resolve();
	}

	function run(keys) {
		if (!keys.length || state.busy) {
			return;
		}

		setBusy(true);
		keys.forEach(function (key) { setStatus(key, 'pending'); });
		showProgress(0, keys.length);

		saveIfChanged()
			.then(function () {
				return window.tapLangRunTranslation(keys, {
					chunkSize:    config.chunkSize,
					restUrl:      config.restUrl,
					restNonce:    config.restNonce,
					postId:       config.postId,
					sourcePostId: config.sourcePostId,
					onProgress: function (progress) {
						progress.okKeys.forEach(function (key) { setStatus(key, 'ok'); });
						progress.failedKeys.forEach(function (key) { setStatus(key, 'error'); });
						showProgress(progress.done, keys.length);
					},
				});
			})
			.then(function (result) {
				var done = result.doneKeys || [];

				// Cokolwiek zapisało się na serwerze, edytor musi to wczytać — dalsza praca
				// na starych danych i zapis cofnęłyby tłumaczenie. Reszta pól zostaje
				// na liście zmian.
				if (done.length) {
					var partial = result.aborted || (result.failedKeys || []).length;
					if (partial) {
						showResult(formatCount(i18n.partialSaved, done.length, keys.length));
					}
					return sleep(partial ? 1500 : 0)
						.then(refreshEditor)
						.then(function () {
							setBusy(false);
							forgetKeys(done);
							var box = find('.taplang-progress');
							if (box) {
								box.hidden = true;
							}
							if (!state.keys.length) {
								closeModal();
							}
						})
						.catch(function () {
							// Pełne przeładowanie już ruszyło (reloadEditor).
						});
				}

				setBusy(false);
				state.remaining = (result.remainingKeys || []).concat(result.failedKeys || []);
				showResult(result.message || i18n.translateError);
				var retry = find('.taplang-changes-retry');
				if (retry) {
					retry.hidden = !state.remaining.length;
				}
			})
			.catch(function (err) {
				window.console.error('[TapLang]', err);
				setBusy(false);
				showResult(i18n.translateError);
			});
	}

	// admin-ajax.php czyta $_POST, więc FormData zamiast JSON-a (jak w sidebar-panel.js).
	function postAjax(action, payload) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', config.nonce);
		Object.keys(payload || {}).forEach(function (key) {
			body.append(key, payload[key]);
		});

		return window.fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (res) { return res.json(); });
	}

	function markSynced() {
		if (state.busy) {
			return;
		}
		setBusy(true);

		postAjax('taplang_mark_synced', { post_id: config.postId })
			.then(function (json) {
				setBusy(false);
				if (!json || !json.success) {
					showResult((json && json.data && json.data.message) || i18n.translateError);
					return;
				}
				state.keys = [];
				closeModal();
				renderSummary();
				renderBadge();
				toast(i18n.markedSynced);
			})
			.catch(function (err) {
				window.console.error('[TapLang]', err);
				setBusy(false);
				showResult(i18n.translateError);
			});
	}

	/**
	 * Sekcja w Ustawieniach strony renderuje się z konfiguracji z chwili otwarcia
	 * edytora — po „Zostaw jak jest” trzeba ją poprawić przy każdym otwarciu.
	 */
	function renderSummary() {
		if (state.keys.length) {
			return;
		}
		Array.prototype.forEach.call(document.querySelectorAll('[data-taplang-summary]'), function (summary) {
			var source = summary.querySelector('.taplang-el-summary__source');
			var status = document.createElement('p');
			status.textContent = i18n.upToDate;
			while (summary.firstChild) {
				summary.removeChild(summary.firstChild);
			}
			summary.appendChild(status);
			if (source) {
				summary.appendChild(source);
			}
		});
	}

	// --- „Przetłumacz ponownie z oryginału” dla jednego widżetu ---

	function hasTexts(container) {
		return !!(container && config.elements && config.elements[container.id]);
	}

	/** Wiersz repeatera po `_id` (w razie braku — po pozycji), tak jak adresuje go Elementor. */
	function repeaterItem(container, field) {
		var repeater = container.repeaters && container.repeaters[field.repeater];
		var children = repeater && repeater.children ? repeater.children : [];
		if (field.item) {
			for (var i = 0; i < children.length; i++) {
				if (children[i].settings && children[i].settings.get('_id') === field.item) {
					return children[i];
				}
			}
		}
		return children[field.index] || null;
	}

	/**
	 * Teksty z serwera wstawiamy komendami Elementora jako jeden krok historii —
	 * Ctrl+Z cofa całe tłumaczenie widżetu, a zapis idzie zwykłym „Aktualizuj”.
	 */
	function applyFields(container, fields) {
		var historyId = null;
		var applied   = 0;

		try {
			historyId = $e.internal('document/history/start-log', { type: 'change', title: i18n.retranslate });
		} catch (err) {
			historyId = null;
		}

		try {
			fields.forEach(function (field) {
				var target = field.repeater ? repeaterItem(container, field) : container;
				var key    = field.repeater ? field.field : field.setting;
				if (!target || !key) {
					return;
				}
				var settings  = {};
				settings[key] = field.value;
				$e.run('document/elements/settings', { container: target, settings: settings, options: { external: true } });
				applied++;
			});
		} finally {
			if (null !== historyId) {
				try {
					$e.internal('document/history/end-log', { id: historyId });
				} catch (err) {
					// Bez grupowania każde pole cofa się osobno — nic więcej się nie psuje.
				}
			}
		}

		return applied;
	}

	function retranslate(container) {
		if (!container || state.busy) {
			return;
		}
		if (!hasTexts(container)) {
			toast(i18n.noTexts);
			return;
		}

		state.busy = true;
		toast(i18n.retranslating);

		window.fetch(config.restUrl + config.route, {
			method:      'POST',
			credentials: 'same-origin',
			headers:     { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
			body:        JSON.stringify({ post_id: config.postId, element_id: container.id }),
		})
			.then(function (res) {
				return res.json().then(function (json) { return { ok: res.ok, json: json || {} }; });
			})
			.then(function (response) {
				state.busy = false;
				var fields = response.json.fields || [];
				if ((response.json.errors || []).length) {
					window.console.warn('[TapLang]', response.json.errors);
				}
				if (!response.ok || !fields.length) {
					toast(response.json.message || i18n.translateError);
					return;
				}
				toast(String(i18n.retranslated).replace('%d', applyFields(container, fields)));
			})
			.catch(function (err) {
				state.busy = false;
				window.console.error('[TapLang]', err);
				toast(i18n.translateError);
			});
	}

	/** Pozycja w menu prawego przycisku widżetu (podgląd i Struktura). */
	var contextMenuAdded = false;
	function addContextMenu() {
		if (contextMenuAdded || !window.elementor || !elementor.hooks) {
			return;
		}
		contextMenuAdded = true;
		elementor.hooks.addFilter('elements/widget/contextMenuGroups', function (groups, view) {
			groups.push({
				name:    'taplang',
				actions: [ {
					name:      'taplang_retranslate',
					icon:      'eicon-sync',
					title:     i18n.retranslate,
					isEnabled: function () {
						return !state.busy && hasTexts(view.getContainer());
					},
					callback:  function () {
						retranslate(view.getContainer());
					},
				} ],
			});
			return groups;
		});
	}
	addContextMenu();

	$(document)
		.on('click', '.taplang-el-open-changes', openModal)
		.on('click', '.taplang-elementor-changes [data-taplang-close]', closeModal)
		.on('click', '.taplang-elementor-changes .taplang-changes-translate-selected', function () { run(selectedKeys()); })
		.on('click', '.taplang-elementor-changes .taplang-changes-retry', function () { run(state.remaining.slice()); })
		.on('click', '.taplang-elementor-changes .taplang-changes-mark-synced', markSynced)
		.on('keydown', function (event) {
			var el = modal();
			if ('Escape' === event.key && el && !el.hidden) {
				event.stopPropagation();
				closeModal();
			}
		});

	window.addEventListener('elementor/init', function () {
		addContextMenu();

		if (elementor.channels && elementor.channels.editor) {
			// Przycisk „Przetłumacz ponownie z oryginału” w zakładce Zaawansowane widżetu.
			elementor.channels.editor.on('taplang:retranslate', function (controlView) {
				retranslate(controlView.container || (controlView.options && controlView.options.container));
			});

			elementor.channels.editor.on('page_settings:' + config.sectionId + ':activated', function () {
				window.setTimeout(renderSummary, 0);
			});
		}

		if (!state.keys.length) {
			return;
		}

		// Okno i przycisk dopiero, gdy edytor naprawdę działa: ekran ładowania Elementora
		// zniknął, a podgląd ma treść. Jeśli Elementor się nie wczyta (np. błąd serwera
		// na jego skryptach), nie pokazujemy niczego — inaczej okno nad ekranem
		// ładowania wyglądałoby, jakby to ono blokowało edytor.
		var started = Date.now();
		var timer   = window.setInterval(function () {
			var loading = document.getElementById('elementor-loading');
			var ready   = elementor.$previewContents && elementor.$previewContents.find('.elementor').length > 0 &&
				(!loading || 'none' === window.getComputedStyle(loading).display || '0' === window.getComputedStyle(loading).opacity);

			if (!ready && Date.now() - started < 120000) {
				return;
			}
			window.clearInterval(timer);
			if (!ready) {
				return;
			}
			try {
				renderBadge();
				if (!wasDismissed()) {
					openModal();
				}
			} catch (err) {
				window.console.error('[TapLang]', err);
			}
		}, 500);
	});
}(window, document, jQuery));
