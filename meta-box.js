window.wp = window.wp || {};
wp.domReady(function() {
    if (!wp.plugins || !wp.editPost || !wp.data || !wp.element) {
        return;
    }
    function handleAjaxRequest(data) {
        return new Promise(function(resolve, reject) {
            jQuery.post(ajaxurl, data, function(response) {
                resolve(response);
            }).fail(function(jqXHR, textStatus, errorThrown) {
                reject(errorThrown);
            });
        });
    }
    wp.plugins.registerPlugin('ai-alt-tags-sidebar', {
        render: function() {
            var postId = wp.data.select('core/editor').getCurrentPostId();
            var data = {
                'action': 'refresh_meta_box',
                'postId': postId,
                'nonce': aiAltTags.nonce
            };
            var useState = wp.element.useState;
            var metaBoxContentState = useState('');
            var metaBoxContent = metaBoxContentState[0];
            var setMetaBoxContent = metaBoxContentState[1];
            var useEffect = wp.element.useEffect;
            useEffect(function() {
                handleAjaxRequest(data).then(function(response) {
                    setMetaBoxContent(response);
                }).catch(function(error) {
                });
            }, []);
            return wp.element.createElement(
                wp.editPost.PluginSidebar,
                {
                    name: 'ai-alt-tags-sidebar',
                    icon: 'admin-post',
                    title: 'BoardingAI Alt.Txt',
                },
                wp.element.createElement(
                    wp.components.PanelBody,
                    {},
                    metaBoxContent
                )
            );
        },
    });
    function handlePostAttributeChange() {
        var postId = wp.data.select('core/editor').getCurrentPostId();
        var data = {
            'action': 'refresh_meta_box',
            'postId': postId,
            'nonce': aiAltTags.nonce
        };
        setTimeout(function() {
            handleAjaxRequest(data).then(function(response) {
                jQuery('#ai_alt_tags_meta_box .inside').html(response);
            }).catch(function(error) {
            });
        }, 6000);
    }
    wp.data.subscribe(function() {
        if (!wp.data.select('core/editor').isSavingPost()) {
            return;
        }
        if (!wp.data.select('core/editor').didPostSaveRequestSucceed()) {
            return;
        }
        handlePostAttributeChange();
    });
    var featuredImageId = wp.data.select('core/editor').getEditedPostAttribute('featured_media');
    wp.data.subscribe(function() {
        var newFeaturedImageId = wp.data.select('core/editor').getEditedPostAttribute('featured_media');
        if (featuredImageId !== newFeaturedImageId) {
            featuredImageId = newFeaturedImageId;
            handlePostAttributeChange();
        }
    });
    var featuredImageAltText = wp.data.select('core/editor').getEditedPostAttribute('_wp_attachment_image_alt');
    wp.data.subscribe(function() {
        var newFeaturedImageAltText = wp.data.select('core/editor').getEditedPostAttribute('_wp_attachment_image_alt');
        if (featuredImageAltText !== newFeaturedImageAltText) {
            featuredImageAltText = newFeaturedImageAltText;
            handlePostAttributeChange();
        }
    });
    var postMetaData = wp.data.select('core/editor').getEditedPostAttribute('meta');
    wp.data.subscribe(function() {
        var newPostMetaData = wp.data.select('core/editor').getEditedPostAttribute('meta');
        if (postMetaData !== newPostMetaData) {
            postMetaData = newPostMetaData;
            handlePostAttributeChange();
        }
    });
});