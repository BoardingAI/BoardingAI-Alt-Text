jQuery(document).ready(function($) {
  var processing = false;
  jQuery('#bulk-edit-button').on('click', function () {
    processing = true;
    jQuery(this).attr('disabled', true);
    jQuery('#batch-ai-progress span').css('width', '0');
    jQuery('#batch-ai-progress-wrapper span.progress-text').text(0);
    jQuery('#batch-ai-progress-wrapper').show();
    jQuery.ajax({
      url: ai_alt_tags.ajax_url,
      method: 'POST',
      data: { 'action': 'disable_notifications' },
      success: function (rsp) {
        console.log('Notifications successfully disabled');
        ajaxParseIds(1);
      },
      error: function (error) {
        console.error('Error disabling notifications:', error);
      },
    });
  });
  window.onbeforeunload = confirmAiAltProcessExit;
  function confirmAiAltProcessExit() {
    if (jQuery('#batch-ai-alt').attr('disabled')) {
      return "You have attempted to leave this page. Are you sure?";
    }
  }
  jQuery('.settings-expander').on('click', function(e) {
    e.preventDefault();
    jQuery(this).toggleClass('expanded');
    jQuery(this).next('div').slideToggle();
  });
  jQuery('.notice-dismiss').on('click', function(e) {
    e.preventDefault();
    jQuery(this).parent().hide();
  });
  jQuery('select[name="language"]').on('change', function() {
    var selectedLanguage = jQuery(this).val();
    var apiVersionInput = jQuery('#api_version');
    if (selectedLanguage === 'en') {
        apiVersionInput.val('v4.0');
    } else {
        apiVersionInput.val('v3.2');
    }
  });
  jQuery('select[name="language"]').trigger('change');
  jQuery('input[name="batch_processing"]').on('change', function() {
    if (jQuery('#batch_overwrite_specific').is(':checked')) {
      jQuery('select[name="specific_version"]').removeAttr('disabled');
    } else {
      jQuery('select[name="specific_version"]').attr('disabled', 'disabled');
    }
  });
  jQuery('#post_editing, #automatic_overwrite').on('change', function() {
    if (this.id == 'post_editing' && this.checked) {
        jQuery('#automatic_overwrite').prop('checked', false);
    } else if (this.id == 'automatic_overwrite' && this.checked) {
        jQuery('#post_editing').prop('checked', false);
    }
  });
  jQuery('#bulk_generate, #bulk_overwrite').on('change', function() {
    if (this.id == 'bulk_generate' && this.checked) {
        jQuery('#bulk_overwrite').prop('checked', false);
    } else if (this.id == 'bulk_overwrite' && this.checked) {
        jQuery('#bulk_generate').prop('checked', false);
    }
  });
  async function ajaxParseIds(page) {
    jQuery.ajax({
      url: ai_alt_tags.rest_url + '&page=' + page,
      method: 'GET',
      success: function (rsp, status, xhr) {
        var maxPages = parseInt(xhr.getResponseHeader('X-WP-TotalPages'), 10);
        if (isNaN(maxPages) || maxPages === 0) {
          console.error('Error: No posts found or an error occurred. Response:', rsp, 'Status:', status, 'XHR:', xhr);
          alert('No posts found or an error occurred. Please check the console for more details.');
          jQuery('#batch-ai-progress-wrapper').hide();
          jQuery('#batch-ai-alt').removeAttr('disabled');
          processing = false;
          return;
        }
        var totalProgress = (page / maxPages) * 100;
        console.log('Page:', page, 'Max Pages:', maxPages, 'Total Progress:', totalProgress);
        let completedPosts = 0;
        const promises = rsp.map(function (p, i) {
          return new Promise(function (resolve, reject) {
            setTimeout(function () {
              jQuery.ajax({
                url: ai_alt_tags.ajax_url,
                method: 'POST',
                data: { 'action': 'ai_alt_tag', 'pid': p, 'is_bulk': 1 },
                beforeSend: function() {
                  console.log('Sending AJAX request with data:', { 'action': 'ai_alt_tag', 'pid': p, 'is_bulk': 1 });
                },
                success: function (rsp) {
                  completedPosts++;
                  var postProgress = (completedPosts / (10 * maxPages)) * 100;
                  var overallProgress = totalProgress + postProgress / maxPages;
                  console.log('Completed Posts:', completedPosts, 'Post Progress:', postProgress, 'Overall Progress:', overallProgress);
                  jQuery('#batch-ai-progress span').css('width', overallProgress + '%');
                  jQuery('#batch-ai-progress-wrapper span.progress-text').text(overallProgress.toFixed(2));
                  resolve();
                },
                error: function (error) {
                  console.error('Error processing post ID:', p, error);
                  resolve();
                },
              });
            }, i * 20);
          });
        });
        Promise.all(promises)
        .then(function () {
          if (page < maxPages) {
            ajaxParseIds(page + 1);
          } else {
            jQuery.ajax({
              url: ai_alt_tags.ajax_url,
              method: 'POST',
              data: { 'action': 'enable_notifications' },
              success: function (rsp) {
                console.log('Notifications successfully enabled');
                jQuery('#batch-ai-progress span').css('width', '100%');
                jQuery('#batch-ai-alt').removeAttr('disabled');
                alert('Finished!');
                jQuery('#batch-ai-progress-wrapper').hide();
                processing = false;
              },
              error: function (error) {
                console.error('Error enabling notifications:', error);
              },
            });
          }
        });
      },
      error: function (error) {
        console.error('Error fetching posts:', error);
        alert('An error occurred while fetching posts. Please check the console for more details.');
        jQuery('#batch-ai-progress-wrapper').hide();
        jQuery('#batch-ai-alt').removeAttr('disabled');
        processing = false;
      },
    });
  }
});