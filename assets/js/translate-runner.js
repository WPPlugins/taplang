/* global window */
/**
 * Dzieli listę kluczy pól na paczki i tłumaczy je sekwencyjnie przez
 * /taplang/v1/translate-post (only_fields), zamiast jednego dużego żądania.
 * Każda paczka jest już dziś atomowa po stronie PHP (PostTranslator zapisuje
 * i robi SyncTracker::snapshot_fields() na końcu każdego wywołania) — więc
 * zerwane połączenie gubi najwyżej jedną paczkę, a nie całą robotę.
 */
(function (window) {
	'use strict';

	window.tapLangRunTranslation = function (keys, options) {
		options = options || {};

		var restUrl      = options.restUrl;
		var restNonce    = options.restNonce;
		var postId       = options.postId;
		var sourcePostId = options.sourcePostId;
		var onProgress   = options.onProgress || function () {};

		if (!keys.length) {
			return Promise.resolve({ aborted: false, doneKeys: [], failedKeys: [] });
		}

		// Paczka skonfigurowana (domyslnie 5) daje 1 zadanie przy malych zestawach
		// pol -- pasek postepu skacze od razu z 0% na 100%. Ograniczamy jej
		// rozmiar tak, zeby bylo co najmniej ~20 krokow (min. 1 pole na zadanie).
		var configuredSize = options.chunkSize || 5;
		var chunkSize       = Math.max(1, Math.min(configuredSize, Math.ceil(keys.length / 20)));

		var chunks = [];
		for (var i = 0; i < keys.length; i += chunkSize) {
			chunks.push(keys.slice(i, i + chunkSize));
		}

		var total     = keys.length;
		var doneKeys  = [];
		var failedKeys = [];

		function preventUnload(e) {
			e.preventDefault();
			e.returnValue = '';
		}

		window.addEventListener('beforeunload', preventUnload);

		function processedCount() {
			return doneKeys.length + failedKeys.length;
		}

		function abort(message) {
			window.removeEventListener('beforeunload', preventUnload);
			return {
				aborted:       true,
				doneKeys:      doneKeys,
				failedKeys:    failedKeys,
				remainingKeys: keys.slice(processedCount()),
				message:       message || '',
			};
		}

		function runChunk(index) {
			if (index >= chunks.length) {
				window.removeEventListener('beforeunload', preventUnload);
				// Krotka pauza, zeby pasek postepu zdazyl pokazac 100% zanim
				// wywolujacy zrobi window.location.reload().
				return new Promise(function (resolve) {
					window.setTimeout(function () {
						resolve({ aborted: false, doneKeys: doneKeys, failedKeys: failedKeys });
					}, 400);
				});
			}

			var chunk = chunks[index];

			return window.fetch(restUrl + 'taplang/v1/translate-post', {
				method:      'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce':   restNonce,
				},
				body: JSON.stringify({
					post_id:        postId,
					source_post_id: sourcePostId,
					only_fields:    chunk,
				}),
			})
			.then(function (res) {
				return res.json().then(function (json) { return { ok: res.ok, json: json }; });
			})
			.then(function (result) {
				if (!result.ok) {
					return abort((result.json && result.json.message) || '');
				}

				var errors     = (result.json && result.json.errors) || [];
				var errorKeys  = errors.map(function (e) { return e.field; });
				var chunkOk    = chunk.filter(function (k) { return errorKeys.indexOf(k) === -1; });
				var chunkFailed = chunk.filter(function (k) { return errorKeys.indexOf(k) !== -1; });

				doneKeys   = doneKeys.concat(chunkOk);
				failedKeys = failedKeys.concat(chunkFailed);

				onProgress({
					done:       processedCount(),
					total:      total,
					okKeys:     chunkOk,
					failedKeys: chunkFailed,
				});

				return runChunk(index + 1);
			})
			.catch(function (err) {
				return abort(err && err.message);
			});
		}

		return Promise.resolve(runChunk(0));
	};
})(window);
