/* global tapLangGutenberg, wp */
(function () {
	if ( typeof tapLangGutenberg === 'undefined' ) { return; }

	var el         = wp.element.createElement;
	var Fragment   = wp.element.Fragment;
	var useState   = wp.element.useState;
	var PanelBody  = wp.components.PanelBody;
	var Button     = wp.components.Button;
	var Spinner    = wp.components.Spinner;
	var Modal      = wp.components.Modal;
	var CheckboxControl = wp.components.CheckboxControl;

	var data = tapLangGutenberg;

	// admin-ajax.php czyta $_POST -- wp.apiFetch({url: ajaxUrl}) wysyla JSON body,
	// wiec trzeba zwyklego window.fetch z FormData (jak assets/js/post-list.js).
	function postAjax(action, payload) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', data.nonce);
		Object.keys(payload || {}).forEach(function (key) {
			body.append(key, payload[key]);
		});

		return window.fetch(data.ajaxUrl, {
			method:      'POST',
			credentials: 'same-origin',
			body:        body,
		}).then(function (res) {
			return res.json();
		});
	}

	// --- Inline ikona tłumaczenia (Format API) ---
	var TranslateIcon = function () {
		return el('svg', {
			xmlns: 'http://www.w3.org/2000/svg',
			viewBox: '0 0 24 24',
			width: '20',
			height: '20',
			fill: 'currentColor',
		},
			el('path', {
				d: 'M12.87 15.07l-2.54-2.51.03-.03A17.52 17.52 0 0 0 14.07 6H17V4h-7V2H8v2H1v2h11.17C11.5 7.92 10.44 9.75 9 11.35 8.07 10.32 7.3 9.19 6.69 8h-2c.73 1.63 1.73 3.17 2.98 4.56l-5.09 5.02L4 19l5-5 3.11 3.11.76-2.04zM18.5 10h-2L12 22h2l1.12-3h4.75L21 22h2l-4.5-12zm-2.62 7l1.62-4.33L19.12 17h-3.24z',
			})
		);
	};

	if (
		wp.richText && wp.richText.registerFormatType &&
		wp.blockEditor && wp.blockEditor.RichTextToolbarButton &&
		data.currentLang && data.defaultLang && data.currentLang !== data.defaultLang
	) {
		wp.richText.registerFormatType('taplang/translate', {
			title: data.i18n.translateSelection,
			tagName: 'span',
			className: 'taplang-translate-fmt',
			edit: function EditTranslate(props) {
				var value       = props.value;
				var onChange    = props.onChange;
				var hasSelection = value && value.start !== undefined && value.end !== undefined
					&& value.start !== value.end;

				if (!hasSelection) {
					return null;
				}

				// name: 'unknown' renderuje przycisk wprost w pasku narzedzi bloku
				// (obok B / I / link) -- FormatToolbar w rdzeniu WP renderuje sloty
				// RichText.ToolbarControls.{bold,italic,link,unknown} przed menu
				// "Wiecej", ktore sortuje pozycje alfabetycznie po title i ignoruje
				// displayIndex.
				return el(wp.blockEditor.RichTextToolbarButton, {
					name: 'unknown',
					icon: el(TranslateIcon),
					title: data.i18n.translateSelection,
					onClick: function () {
						var start = value.start;
						var end   = value.end;

						try {
							var sliced       = wp.richText.slice(value, start, end);
							var selectedText = wp.richText.getTextContent(sliced);
							if (!selectedText.trim()) return;

							wp.apiFetch({
								path: '/taplang/v1/translate',
								method: 'POST',
								data: {
									text:        selectedText,
									source_lang: data.defaultLang,
									target_lang: data.currentLang,
								},
							}).then(function (response) {
								if (response && response.translated_text) {
									var newValue = wp.richText.insert(value, response.translated_text, start, end);
									onChange(newValue);
								}
							}).catch(function () {});
						} catch (e) {}
					},
				});
			},
		});
	}

	// --- Token counter helper ---
	function renderUsageBar() {
		var today   = data.usageToday || 0;
		var limit   = data.usageLimit || 100;
		var pct     = Math.min(Math.round((today / limit) * 100), 100);
		var barColor = pct >= 80 ? '#d63638' : '#2271b1';

		return el('div', { style: { marginTop: '12px', borderTop: '1px solid #f0f0f1', paddingTop: '10px' } },
			el('div', {
				style: {
					display: 'flex',
					justifyContent: 'space-between',
					fontSize: '11px',
					color: '#757575',
					marginBottom: '4px',
				},
			},
				el('span', {}, data.i18n.apiUsage),
				el('span', {}, today + ' / ' + limit)
			),
			el('div', { style: { background: '#f0f0f1', borderRadius: '2px', height: '4px' } },
				el('div', {
					style: {
						width: pct + '%',
						height: '100%',
						background: barColor,
						borderRadius: '2px',
						transition: 'width 0.3s',
					},
				})
			)
		);
	}

	function formatCount(template, done, total) {
		return template.replace('%1$d', done).replace('%2$d', total);
	}

	// --- Sekcja "Zmiany w oryginale" ---
	// data.changedFields to lista { key, label, diff_html } zbudowana po stronie PHP
	// przez ChangesDiffRenderer — ten sam renderer zasila metabox edytora klasycznego.
	var ChangesSection = function () {
		var _open      = useState(false);
		var isOpen     = _open[0];
		var setIsOpen  = _open[1];

		var rows = data.changedFields || [];

		var _selected     = useState(rows.map(function (row) { return row.key; }));
		var selectedKeys  = _selected[0];
		var setSelected   = _selected[1];

		var _busy    = useState(false);
		var isBusy   = _busy[0];
		var setBusy  = _busy[1];

		var _statusMap    = useState({});
		var statusMap     = _statusMap[0];
		var setStatusMap  = _statusMap[1];

		var _progress    = useState(null);
		var progress     = _progress[0];
		var setProgress  = _progress[1];

		var _partial    = useState(null);
		var partial     = _partial[0];
		var setPartial  = _partial[1];

		if (!data.sourcePostId) { return null; }

		function onError() {
			setBusy(false);
			if (wp.data.dispatch('core/notices')) {
				wp.data.dispatch('core/notices').createErrorNotice(data.i18n.translateError, { isDismissible: true });
			}
		}

		function callTranslatePost(keys) {
			if (!keys.length) { return; }

			var total = keys.length;
			setBusy(true);
			setPartial(null);

			var nextStatus = Object.assign({}, statusMap);
			keys.forEach(function (key) { nextStatus[key] = 'pending'; });
			setStatusMap(nextStatus);
			setProgress({ done: 0, total: total });

			window.tapLangRunTranslation(keys, {
				chunkSize:      data.chunkSize,
				restUrl:        data.restUrl,
				restNonce:      data.restNonce,
				postId:         data.postId,
				sourcePostId:   data.sourcePostId,
				onProgress: function (p) {
					setStatusMap(function (prev) {
						var next = Object.assign({}, prev);
						p.okKeys.forEach(function (key) { next[key] = 'ok'; });
						p.failedKeys.forEach(function (key) { next[key] = 'error'; });
						return next;
					});
					setProgress({ done: p.done, total: total });
				},
			}).then(function (result) {
				if (result.failedKeys.length) {
					console.warn('[TapLang] ' + result.failedKeys.length + ' fields could not be translated.');
				}

				if (result.aborted) {
					setBusy(false);
					setPartial({
						message:  formatCount(data.i18n.partialSaved, result.doneKeys.length, total),
						remaining: result.remainingKeys,
					});
					return;
				}

				window.location.reload();
			}).catch(onError);
		}

		function markSynced() {
			setBusy(true);
			postAjax('taplang_mark_synced', { post_id: data.postId }).then(function (response) {
				if (response.success) {
					window.location.reload();
				} else {
					onError();
				}
			}).catch(onError);
		}

		function toggleKey(key) {
			setSelected(function (prev) {
				return prev.indexOf(key) === -1
					? prev.concat([key])
					: prev.filter(function (k) { return k !== key; });
			});
		}

		if (rows.length === 0) {
			return el('p', { style: { fontSize: '12px', color: '#00a32a', margin: '0 0 10px' } }, data.i18n.changesNone);
		}

		var modal = isOpen
			? el(Modal, {
				title: data.i18n.changesTitle,
				onRequestClose: function () { setIsOpen(false); },
				style: { maxWidth: '900px' },
			},
				el('p', {}, data.i18n.changesIntro),
				el('div', { className: 'taplang-changes__list' },
					rows.map(function (row) {
						var status = statusMap[row.key];
						var statusEl = status
							? el('span', {
								className: 'dashicons ' + ( status === 'ok' ? 'dashicons-yes-alt' : status === 'error' ? 'dashicons-dismiss' : 'dashicons-clock' ),
								style: { color: status === 'ok' ? '#00a32a' : status === 'error' ? '#d63638' : '#757575', marginLeft: '6px' },
							})
							: null;

						return el('div', {
							key: row.key,
							style: { padding: '10px 0', borderBottom: '1px solid #f0f0f1' },
						},
							el('div', { style: { display: 'flex', alignItems: 'center' } },
								el(CheckboxControl, {
									label: row.label,
									checked: selectedKeys.indexOf(row.key) !== -1,
									disabled: isBusy,
									onChange: function () { toggleKey(row.key); },
								}),
								statusEl
							),
							el('div', {
								className: 'taplang-changes__diff',
								dangerouslySetInnerHTML: { __html: row.diff_html },
							})
						);
					})
				),
				progress
					? el('div', { style: { marginTop: '12px' } },
						el('progress', { value: progress.done, max: progress.total, style: { width: '100%', height: '8px' } }),
						el('p', { style: { fontSize: '12px', color: '#757575', margin: '6px 0 0' } },
							formatCount(data.i18n.translatingCount, progress.done, progress.total)
						)
					)
					: null,
				partial
					? el('p', { style: { fontWeight: '600', marginTop: '12px' } }, partial.message)
					: null,
				el('div', { style: { display: 'flex', gap: '8px', marginTop: '16px' } },
					partial
						? el(Button, {
							variant: 'primary',
							onClick: function () { callTranslatePost(partial.remaining); },
						}, data.i18n.retryRemaining)
						: el(Button, {
							variant: 'primary',
							disabled: isBusy || !selectedKeys.length,
							onClick: function () { callTranslatePost(selectedKeys); },
						}, isBusy ? data.i18n.translating : data.i18n.translateSelected),
					el(Button, { variant: 'secondary', disabled: isBusy, onClick: markSynced }, data.i18n.leaveAsIs),
					el(Button, { variant: 'tertiary', onClick: function () { setIsOpen(false); } }, data.i18n.close)
				)
			)
			: null;

		return el('div', { style: { marginBottom: '10px' } },
			el(Button, {
				variant: 'primary',
				onClick: function () { setIsOpen(true); },
				style: { width: '100%', justifyContent: 'center' },
			}, data.i18n.changesTitle + ' (' + rows.length + ')'),
			modal
		);
	};

	// --- „Przetłumacz całą stronę": modal potwierdzenia + postęp ---
	// Wcześniej klik od razu nadpisywał treść tłumaczenia bez pytania i bez
	// widocznego postępu poza tekstem na przycisku -- teraz najpierw pokazuje
	// listę pól i liczbę do przetłumaczenia, dopiero „Przetłumacz” startuje.
	var TranslatePageModal = function () {
		var _isOpen         = useState(false);
		var isOpen          = _isOpen[0];
		var setIsOpen       = _isOpen[1];

		var _loadingFields  = useState(false);
		var isLoadingFields = _loadingFields[0];
		var setLoadingFields = _loadingFields[1];

		var _fields    = useState([]);
		var fields     = _fields[0];
		var setFields  = _fields[1];

		var _busy    = useState(false);
		var isBusy   = _busy[0];
		var setBusy  = _busy[1];

		var _statusMap    = useState({});
		var statusMap     = _statusMap[0];
		var setStatusMap  = _statusMap[1];

		var _progress    = useState(null);
		var progress     = _progress[0];
		var setProgress  = _progress[1];

		var _partial    = useState(null);
		var partial     = _partial[0];
		var setPartial  = _partial[1];

		if (!data.sourcePostId) { return null; }

		function notifyError() {
			setBusy(false);
			setLoadingFields(false);
			if (wp.data.dispatch('core/notices')) {
				wp.data.dispatch('core/notices').createErrorNotice(data.i18n.translateError, { isDismissible: true });
			}
		}

		function openModal() {
			setIsOpen(true);
			setLoadingFields(true);
			setFields([]);
			setStatusMap({});
			setProgress(null);
			setPartial(null);

			wp.apiFetch({ path: '/taplang/v1/translatable-fields/' + data.sourcePostId + '?translation_id=' + data.postId })
				.then(function (response) {
					setFields(response.fields || []);
					setLoadingFields(false);
				})
				.catch(function () {
					setIsOpen(false);
					notifyError();
				});
		}

		function closeModal() {
			if (isBusy) { return; }
			setIsOpen(false);
		}

		function runTranslate(keys) {
			if (!keys.length) { return; }

			var total = keys.length;
			setBusy(true);
			setPartial(null);

			var nextStatus = {};
			keys.forEach(function (key) { nextStatus[key] = 'pending'; });
			setStatusMap(nextStatus);
			setProgress({ done: 0, total: total });

			window.tapLangRunTranslation(keys, {
				chunkSize:    data.chunkSize,
				restUrl:      data.restUrl,
				restNonce:    data.restNonce,
				postId:       data.postId,
				sourcePostId: data.sourcePostId,
				onProgress: function (p) {
					setStatusMap(function (prev) {
						var next = Object.assign({}, prev);
						p.okKeys.forEach(function (key) { next[key] = 'ok'; });
						p.failedKeys.forEach(function (key) { next[key] = 'error'; });
						return next;
					});
					setProgress({ done: p.done, total: total });
				},
			}).then(function (result) {
				if (result.failedKeys.length) {
					console.warn('[TapLang] ' + result.failedKeys.length + ' fields could not be translated.');
				}

				if (result.aborted) {
					setBusy(false);
					setPartial({
						message:   formatCount(data.i18n.partialSaved, result.doneKeys.length, total),
						remaining: result.remainingKeys,
					});
					return;
				}

				window.location.reload();
			}).catch(notifyError);
		}

		var modal = isOpen
			? el(Modal, {
				title: data.i18n.translatePage,
				onRequestClose: closeModal,
				style: { maxWidth: '600px' },
			},
				isLoadingFields
					? el(Spinner)
					: el(Fragment, {},
						el('p', {}, formatCount(data.i18n.translatePageConfirm, fields.length, fields.length)),
						el('p', { style: { color: '#d63638' } }, data.i18n.translatePageWarning),
						el('ul', { className: 'taplang-changes__list', style: { maxHeight: '220px', overflowY: 'auto' } },
							fields.map(function (field) {
								var status = statusMap[field.key];
								var statusEl = status
									? el('span', {
										className: 'dashicons ' + ( status === 'ok' ? 'dashicons-yes-alt' : status === 'error' ? 'dashicons-dismiss' : 'dashicons-clock' ),
										style: { color: status === 'ok' ? '#00a32a' : status === 'error' ? '#d63638' : '#757575', marginLeft: '6px' },
									})
									: null;

								return el('li', { key: field.key, style: { padding: '4px 0' } }, field.label, statusEl);
							})
						),
						progress
							? el('div', { style: { marginTop: '12px' } },
								el('progress', { value: progress.done, max: progress.total, style: { width: '100%', height: '8px' } }),
								el('p', { style: { fontSize: '12px', color: '#757575', margin: '6px 0 0' } },
									formatCount(data.i18n.translatingCount, progress.done, progress.total)
								)
							)
							: null,
						partial
							? el('p', { style: { fontWeight: '600', marginTop: '12px' } }, partial.message)
							: null,
						el('div', { style: { display: 'flex', gap: '8px', marginTop: '16px' } },
							partial
								? el(Button, {
									variant: 'primary',
									onClick: function () { runTranslate(partial.remaining); },
								}, data.i18n.retryRemaining)
								: el(Button, {
									variant: 'primary',
									disabled: isBusy || !fields.length,
									onClick: function () { runTranslate(fields.map(function (f) { return f.key; })); },
								}, isBusy ? data.i18n.translating : data.i18n.translatePage),
							el(Button, { variant: 'tertiary', disabled: isBusy, onClick: closeModal }, data.i18n.cancel)
						)
					)
			)
			: null;

		return el(Fragment, {},
			el(Button, {
				variant:  'primary',
				isSmall:  true,
				onClick:  openModal,
				style:    { width: '100%', justifyContent: 'center', marginBottom: '10px' },
			}, data.i18n.translatePage),
			modal
		);
	};

	// --- Główny panel ---
	var TapLangPanel = function () {
		var _loading       = useState({});
		var loadingMap     = _loading[0];
		var setLoadingMap  = _loading[1];

		var _titleTranslating   = useState(false);
		var isTitleTranslating  = _titleTranslating[0];
		var setTitleTranslating = _titleTranslating[1];

		if (!data.languages || data.languages.length === 0) {
			return el(PanelBody, { title: data.i18n.panelTitle, initialOpen: true },
				el('p', {}, data.i18n.noLanguages),
				renderUsageBar()
			);
		}

		function notifyAjaxError(message) {
			if (wp.data.dispatch('core/notices')) {
				wp.data.dispatch('core/notices').createErrorNotice(
					message || data.i18n.translateError,
					{ isDismissible: true }
				);
			}
		}

		function handleCreate(code) {
			setLoadingMap(function (prev) {
				var next = Object.assign({}, prev);
				next[code] = true;
				return next;
			});

			// Zawsze klonuj z oryginalu (nie z biezacego tlumaczenia) -- serwer i tak
			// to wymusza (AdminController::handle_ajax_clone), ale wysylamy poprawny
			// post_id od razu, zeby _taplang_source_post_id bylo spojne od startu.
			postAjax('taplang_clone_post', {
				post_id:     data.sourcePostId || data.postId,
				target_lang: code,
			}).then(function (response) {
				if (response.success && response.data && response.data.edit_url) {
					window.location.href = response.data.edit_url;
				} else {
					resetLoadingLang(code);
					notifyAjaxError(response.data && response.data.message);
				}
			}).catch(function () {
				resetLoadingLang(code);
				notifyAjaxError();
			});
		}

		function resetLoadingLang(code) {
			setLoadingMap(function (prev) {
				var next = Object.assign({}, prev);
				delete next[code];
				return next;
			});
		}

		function handleTranslateTitle() {
			if (isTitleTranslating) return;
			var currentTitle = wp.data.select('core/editor').getEditedPostAttribute('title');
			if (!currentTitle || !currentTitle.trim()) return;
			setTitleTranslating(true);

			wp.apiFetch({
				path: '/taplang/v1/translate',
				method: 'POST',
				data: {
					text:        currentTitle,
					source_lang: data.defaultLang,
					target_lang: data.currentLang,
				},
			}).then(function (response) {
				setTitleTranslating(false);
				if (response && response.translated_text) {
					var editData = { title: response.translated_text };
					if (wp.url && wp.url.cleanForSlug) {
						editData.slug = wp.url.cleanForSlug(response.translated_text);
					}
					wp.data.dispatch('core/editor').editPost(editData);
				}
			}).catch(function () { setTitleTranslating(false); });
		}

		var items = data.languages.map(function (lang) {
			var isLoading = !!loadingMap[lang.code];
			var isCurrent = lang.code === data.currentLang;

			var rowStyle = Object.assign(
				{
					display:        'flex',
					justifyContent: 'space-between',
					alignItems:     'center',
					padding:        '6px 4px',
					borderBottom:   '1px solid #f0f0f1',
				},
				isCurrent ? { background: '#f0f6fc', borderRadius: '3px' } : {}
			);

			var flagEl = lang.flagUrl
				? el('img', { src: lang.flagUrl, width: 16, height: 12, alt: '', style: { marginRight: '5px', verticalAlign: 'middle', flexShrink: 0 } })
				: null;

			var labelEl = el('span', { style: { fontSize: '13px', display: 'inline-flex', alignItems: 'center' } },
				flagEl,
				lang.name,
				el('code', {
					style: {
						fontSize:     '10px',
						background:   '#f0f0f1',
						padding:      '1px 4px',
						borderRadius: '2px',
						marginLeft:   '6px',
					},
				}, lang.code.toUpperCase())
			);

			var actionEl;
			if ( isLoading ) {
				actionEl = el(Spinner);
			} else if ( isCurrent ) {
				actionEl = el('span', { style: { fontSize: '11px', color: '#2271b1', fontWeight: '600', whiteSpace: 'nowrap' } },
					'▶ ' + data.i18n.currentLang
				);
			} else if ( lang.translationId ) {
				actionEl = el(Button, { href: lang.editUrl, variant: 'secondary', isSmall: true }, data.i18n.editLink);
			} else {
				actionEl = el(Button, {
					variant: 'secondary',
					isSmall: true,
					onClick: function () { handleCreate(lang.code); },
				}, '+ ' + data.i18n.createLink);
			}

			return el('div', { key: lang.code, style: rowStyle }, labelEl, actionEl);
		});

		var translateTitleBtn = (data.currentLang && data.defaultLang && data.currentLang !== data.defaultLang)
			? el('div', { style: { marginBottom: '6px' } },
				el(Button, {
					variant:  'secondary',
					isSmall:  true,
					disabled: isTitleTranslating,
					onClick:  handleTranslateTitle,
					style:    { width: '100%', justifyContent: 'center' },
				},
					isTitleTranslating
						? el(Fragment, {},
							el(Spinner),
							el('span', { style: { marginLeft: '6px' } }, data.i18n.translating)
						)
						: data.i18n.translateTitle
				)
			)
			: null;

		return el(PanelBody, { title: data.i18n.panelTitle, initialOpen: true },
			el(ChangesSection, {}),
			el(TranslatePageModal, {}),
			translateTitleBtn,
			el(Fragment, {}, items),
			renderUsageBar()
		);
	};

	// dashicons-translation -- ten sam co ikona przelacznika jezyka w gornym pasku
	// admina (AdminBarSwitcher.php), zamiast domyslnej ikony "wtyczki".
	var PANEL_ICON = 'translation';

	wp.plugins.registerPlugin('taplang-translations', {
		icon: PANEL_ICON,
		render: function () {
			return el(wp.editPost.PluginSidebarMoreMenuItem, { target: 'taplang-panel', icon: PANEL_ICON }, 'TapLang');
		},
	});

	wp.plugins.registerPlugin('taplang-sidebar', {
		icon: PANEL_ICON,
		render: function () {
			return el(wp.editPost.PluginSidebar, {
				name:  'taplang-panel',
				title: 'TapLang',
				icon:  PANEL_ICON,
			},
				el(TapLangPanel, {})
			);
		},
	});
})();
