jQuery(document).ready(function($) {
    var button = $('<button>')
        .attr('id', 'ai-alt-tags-bulk-edit-media-library')
        .attr('class', 'button media-button select-mode-toggle-button')
        .text(aiAltTagsBulkEdit.buttonText)
        .on('click', function() {
            console.log('Bulk Edit button clicked');
            $.post(ajaxurl, {
                action: 'ai_alt_tags_set_post_content',
                _ajax_nonce: aiAltTagsBulkEdit.nonce,
                pid: p,
                post_editing: '0',
                automatic_overwrite: '0',
                bulk_generate: '0',
                bulk_overwrite: '0',
                process_featured_images: '0',
                uploaded_image_id: null,
                is_bulk: '1'
            }, function(response) {
                console.log('AJAX response:', response);
                if (response.success) {
                    alert(response.data.message);
                } else {
                    alert('An error occurred while processing the images. Please check the console for more details.');
                    console.error(response);
                }
            }).fail(function(jqXHR, textStatus, errorThrown) {
                console.error('AJAX error:', textStatus, errorThrown);
            });
        });
    $('.media-toolbar-secondary').append(button);
});