(function ($) {
	'use strict';

	function selectedPostIds() {
		return $('.mmi-ci-bulk:checked')
			.map(function () {
				return $(this).val();
			})
			.get();
	}

	$(document).on('click', '.mmi-ci-trigger-sync', function () {
		var job = $(this).data('job');
		$.post(mmiCiAdmin.ajaxUrl, {
			action: 'mmi_ci_trigger_job',
			nonce: mmiCiAdmin.nonce,
			job: job,
		}).done(function () {
			window.alert('Job queued.');
		});
	});

	$(document).on('click', '.mmi-ci-details', function () {
		var postId = $(this).data('post-id');
		$.post(mmiCiAdmin.ajaxUrl, {
			action: 'mmi_ci_article_details',
			nonce: mmiCiAdmin.nonce,
			post_id: postId,
		}).done(function (resp) {
			if (!resp.success) {
				return;
			}
			var data = resp.data;
			var lines = [
				data.title,
				'Score: ' + data.score,
				'Recommendation: ' + data.recommendation,
				'',
				'Explanations:',
			];
			(data.explanations || []).forEach(function (e) {
				lines.push('- ' + e);
			});
			window.alert(lines.join('\n'));
		});
	});

	$('#mmi-ci-select-all').on('change', function () {
		$('.mmi-ci-bulk').prop('checked', $(this).is(':checked'));
	});

	$('[data-mmi-ci-action]').on('click', function () {
		var action = $(this).data('mmi-ci-action');
		var ids = selectedPostIds();
		if (!ids.length) {
			window.alert('Select at least one article.');
			return;
		}

		var confirmed = false;
		if (action === 'noindex') {
			if (!window.confirm(mmiCiAdmin.i18n.confirmNoindex)) {
				return;
			}
			confirmed = window.confirm('Final confirmation: apply noindex to ' + ids.length + ' URL(s)?');
			if (!confirmed) {
				return;
			}
		}

		$.post(mmiCiAdmin.ajaxUrl, {
			action: 'mmi_ci_review_action',
			nonce: mmiCiAdmin.nonce,
			review_action: action,
			post_ids: ids,
			reason: $('#mmi-ci-reason').val(),
			confirmed: confirmed ? 1 : 0,
		}).done(function (resp) {
			if (resp.success) {
				window.location.reload();
			} else if (resp.data && resp.data.message) {
				window.alert(resp.data.message);
			}
		});
	});

	$(document).on('click', '.mmi-ci-rollback', function () {
		var actionId = $(this).data('action-id');
		if (!window.confirm('Rollback this action?')) {
			return;
		}
		$.post(mmiCiAdmin.ajaxUrl, {
			action: 'mmi_ci_rollback',
			nonce: mmiCiAdmin.nonce,
			action_id: actionId,
		}).done(function () {
			window.location.reload();
		});
	});
})(jQuery);