<?php
if (!defined('ABSPATH')) {
    exit;
}

$settings_updated = false;
if (isset($_POST['ai_alt_tag_options_nonce']) && wp_verify_nonce($_POST['ai_alt_tag_options_nonce'], 'ai_alt_tag_options_nonce')) {
    update_option('ai_alt_tags_api_key', sanitize_text_field($_POST['api_key']));
    update_option('ai_alt_tags_openai_api_key', sanitize_text_field($_POST['openai_api_key'])); // New field for OpenAI API key
    update_option('ai_alt_tags_api_version', sanitize_text_field($_POST['api_version']));
    if (isset($_POST['custom_language'])) {
        update_option('ai_alt_tags_language', sanitize_text_field($_POST['custom_language']));
    } else {
        update_option('ai_alt_tags_language', $_POST['language']);
    }
    update_option('ai_alt_tags_post_editing', isset($_POST['post_editing']) ? '1' : '0');
    update_option('ai_alt_tags_automatic_overwrite', isset($_POST['automatic_overwrite']) ? '1' : '0');
    update_option('ai_alt_tags_bulk_generate', isset($_POST['bulk_generate']) ? '1' : '0');
    update_option('ai_alt_tags_bulk_overwrite', isset($_POST['bulk_overwrite']) ? '1' : '0');
    update_option('ai_alt_tags_process_featured_images', isset($_POST['process_featured_images']) ? '1' : '0');
    update_option('ai_alt_tags_process_media_library', isset($_POST['process_media_library']) ? '1' : '0');
    update_option('ai_alt_tags_debugging', isset($_POST['debugging']) ? '1' : '0');
    update_option('ai_alt_tags_use_gpt4o', isset($_POST['use_gpt4o']) ? '1' : '0'); // New setting for GPT-4o
    $settings_updated = true;
}

$api_version = get_option('ai_alt_tags_api_version');
$api_key = get_option('ai_alt_tags_api_key');
$openai_api_key = get_option('ai_alt_tags_openai_api_key'); // Retrieve OpenAI API key
$api_version = get_option('ai_alt_tags_api_version');
$post_editing = get_option('ai_alt_tags_post_editing', '0');
$automatic_overwrite = get_option('ai_alt_tags_automatic_overwrite', '0');
$bulk_generate = get_option('ai_alt_tags_bulk_generate', '0');
$bulk_overwrite = get_option('ai_alt_tags_bulk_overwrite', '0');
$language = get_option('ai_alt_tags_language', 'en');
$debugging = get_option('ai_alt_tags_debugging', '0');
$process_featured_images = get_option('ai_alt_tags_process_featured_images', '0');
$process_media_library = get_option('ai_alt_tags_process_media_library', '0');
$use_gpt4o = get_option('ai_alt_tags_use_gpt4o', '0'); // Retrieve the GPT-4o setting
$hasSettings = !empty($api_key);
$totalImages = 0;
$imagesMissingAltText = 0;

if ($hasSettings) {
    $posts = get_posts([
        'post_type' => 'post',
        'posts_per_page' => -1,
    ]);
    foreach ($posts as $post) {
        $dom_doc = new DOMDocument();
        if (!empty($post->post_content)) {
            @$dom_doc->loadHTML(mb_convert_encoding($post->post_content, 'HTML-ENTITIES', 'UTF-8'));
        }
        $image_tags = $dom_doc->getElementsByTagName('img');
        $totalImages += $image_tags->length;
        foreach ($image_tags as $image_tag) {
            $alt = $image_tag->getAttribute('alt');
            if (empty($alt)) {
                $imagesMissingAltText++;
            }
        }
    }
}
?>
<div class="container" style="width: calc(100% - 2rem);">
    <div class="logo">
        <img src="<?php echo plugins_url('assets/boardingai-alt-text-logo.png', __DIR__ . '/index.php'); ?>" alt="BoardingAI Alt.Txt Logo">
    </div>
    <p><?php _e('BoardingAI Alt Text automatically adds Alt Text to your images within your posts and pages, ensuring content is accessible and appealing, boosting SEO, raising reader engagement, and assisting in legal compliance.', 'ai-alt-tags'); ?></p>
    <?php if ($settings_updated) : ?>
        <div id="setting-error-settings_updated" class="notice notice-success settings-error is-dismissible" style="margin: 1rem 0;">
            <p><strong><?php _e('Settings saved.', 'ai-alt-tags'); ?></strong></p>
            <button type="button" class="notice-dismiss"><span class="screen-reader-text"><?php _e('Dismiss this notice.', 'ai-alt-tags'); ?></span></button>
        </div>
    <?php endif; ?>
    <hr>
    <form method="POST">
        <div class="settings-wrapper">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div class="settings-section" style="flex: 1;">
                    <h4><?php _e('General Settings', 'ai-alt-tags'); ?></h4>
                    <div class="field">
                        <div class="label">
                            <label for="api_key"><?php _e('API Key', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <input type="password" id="api_key" name="api_key" value="<?php echo esc_attr($api_key); ?>" />
                        </div>
                    </div>
                    <div class="field">
                        <div class="label">
                            <label for="openai_api_key"><?php _e('OpenAI API Key', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <input type="password" id="openai_api_key" name="openai_api_key" value="<?php echo esc_attr($openai_api_key); ?>" />
                        </div>
                    </div>
                    <div class="field">
                        <div class="label">
                            <label for="language"><?php _e('Alt Text Language', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <select id="language" name="language">
                                <option value="en" <?php selected($language, 'en'); ?>><?php _e('English', 'ai-alt-tags'); ?></option>
                                <option value="fr" <?php selected($language, 'fr'); ?>><?php _e('French', 'ai-alt-tags'); ?></option>
                                <option value="de" <?php selected($language, 'de'); ?>><?php _e('German', 'ai-alt-tags'); ?></option>
                                <option value="id" <?php selected($language, 'id'); ?>><?php _e('Indonesian', 'ai-alt-tags'); ?></option>
                                <option value="ja" <?php selected($language, 'ja'); ?>><?php _e('Japanese', 'ai-alt-tags'); ?></option>
                                <option value="ko" <?php selected($language, 'ko'); ?>><?php _e('Korean', 'ai-alt-tags'); ?></option>
                                <option value="pt-BR" <?php selected($language, 'pt-BR'); ?>><?php _e('Portuguese (Brazilian)', 'ai-alt-tags'); ?></option>
                                <option value="es" <?php selected($language, 'es'); ?>><?php _e('Spanish', 'ai-alt-tags'); ?></option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <div class="label">
                            <label for="process_featured_images"><?php _e('WordPress Database', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <input type="checkbox" id="process_featured_images" name="process_featured_images" value="1" <?php checked(get_option('ai_alt_tags_process_featured_images', '0'), '1'); ?>>
                            <label for="process_featured_images"><?php _e('Include Featured Images', 'ai-alt-tags'); ?></label>
                        </div>
                    </div>
                    <div class="field">
                        <div class="label">
                            <label for="process_media_library"><?php _e('WordPress Database', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <input type="checkbox" id="process_media_library" name="process_media_library" value="1" <?php checked(get_option('ai_alt_tags_process_media_library', '0'), '1'); ?>>
                            <label for="process_media_library"><?php _e('Include Media Library', 'ai-alt-tags'); ?></label>
                        </div>
                    </div>
                    <div class="field">
                        <div class="label">
                            <label for="debugging"><?php _e('Admin Debugging', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <input type="checkbox" id="debugging" name="debugging" value="1" <?php checked($debugging, '1'); ?>>
                            <label for="debugging"><?php _e('Enable Debugging', 'ai-alt-tags'); ?></label>
                        </div>
                    </div>
                    <div class="field">
                        <div class="label">
                            <label for="use_gpt4o"><?php _e('Use GPT-4o Model', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <input type="checkbox" id="use_gpt4o" name="use_gpt4o" value="1" <?php checked($use_gpt4o, '1'); ?>>
                            <label for="use_gpt4o"><?php _e('Enable GPT-4o Model for Alt Text Generation', 'ai-alt-tags'); ?></label>
                        </div>
                    </div>
                    <div style="display: none;">
                        <div class="field">
                            <div class="label">
                                <label for="api_version"><?php _e('Model Version', 'ai-alt-tags'); ?></label>
                            </div>
                            <div class="input">
                                <input type="text" id="api_version" name="api_version" value="<?php echo $api_version; ?>" readonly />
                            </div>
                        </div>
                    </div>
                </div>
                <?php if ($hasSettings) : ?>
                    <div id="image-analysis-wrapper" class="image-analysis-top-right" style="margin-left: 2rem;">
                        <h3><?php _e('Image Analysis Report', 'ai-alt-tags'); ?></h3>
                        <div id="image-analysis-report">
                            <p style="display: flex; justify-content: space-between;">
                                <strong><?php _e('Images without Alt Text:', 'ai-alt-tags'); ?></strong> <span id="missing-alt-text"><?php echo number_format($imagesMissingAltText); ?></span>
                            </p>
                            <p style="display: flex; justify-content: space-between;">
                                <strong><?php _e('Total Number of Published Images:', 'ai-alt-tags'); ?></strong> <span id="total-images"><?php echo number_format($totalImages); ?></span>
                            </p>
                            <p style="display: flex; justify-content: space-between;">
                                <strong><?php _e('Images with Optimized Alt Text Across the Network:', 'ai-alt-tags'); ?></strong> <span id="total-images-processed-number"></span>
                            </p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <hr>
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div class="settings-section" style="flex: 1;">
                    <h4><?php _e('Automatic Alt Text Settings', 'ai-alt-tags'); ?></h4>
                    <div class="field automatic-field">
                        <div class="label">
                            <label for="post_editing"><?php _e('Automatic Generate', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <input type="checkbox" id="post_editing" name="post_editing" value="1" <?php checked($post_editing, '1'); ?>>
                            <label for="post_editing"><?php _e('Automatically generate Alt Text for EMPTY images when you publish or update a post or page.', 'ai-alt-tags'); ?></label>
                        </div>
                    </div>
                    <div class="field automatic-field">
                        <div class="label">
                            <label for="automatic_overwrite"><?php _e('Automatic Overwrite', 'ai-alt-tags'); ?></label>
                        </div>
                        <div class="input">
                            <input type="checkbox" id="automatic_overwrite" name="automatic_overwrite" value="1" <?php checked($automatic_overwrite, '1'); ?>>
                            <label for="automatic_overwrite"><?php _e('Automatically generate Alt Text for ALL images when you publish or update a post or page. This setting will overwrite manually written alt text.', 'ai-alt-tags'); ?></label>
                        </div>
                    </div>
                    <div class="field button-field">
                        <div class="input">
                            <button type="submit" class="wp-core-ui button button-primary custom-button"><?php _e('Save Changes', 'ai-alt-tags'); ?></button>
                        </div>
                    </div>
                </div>
                <div id="boardingai-info-wrapper" class="boardingai-info-top-right" style="margin-left: 2rem;">
                    <h3><?php _e('BoardingAI Alt Text 1.0.0', 'ai-alt-tags'); ?></h3>
                    <p><strong><?php _e('What is alt text?', 'ai-alt-tags'); ?></strong></p>
                    <p><small><?php _e('An alt tag, also known as "alt attribute" and "alt description", is an HTML attribute applied to image tags to provide a text alternative for search engines.', 'ai-alt-tags'); ?></small></p>
                    <p><strong><?php _e('How Image Alt Tags and Meta Data Help SEO', 'ai-alt-tags'); ?></strong></p>
                    <p><small><?php _e('Utilizing alt tags and meta data facilitates precise search engine indexing for improved page ranking. They directly contribute to SEO effectiveness by enhancing image visibility in image-based and organic searches.', 'ai-alt-tags'); ?></small></p>
                    <p><a href="#"><?php _e('Support & Documentation', 'ai-alt-tags'); ?></a></p>
                </div>
            </div>
            <hr>
            <div class="settings-section">
                <h4><?php _e('Bulk Edit Settings', 'ai-alt-tags'); ?></h4>
                <p><?php _e('Generate Alt Text for ALL images within your published posts and pages.', 'ai-alt-tags'); ?></p>
                <div class="field bulk-field">
                    <div class="label">
                        <label for="bulk_generate"><?php _e('Bulk Generate', 'ai-alt-tags'); ?></label>
                    </div>
                    <div class="input">
                        <input type="checkbox" id="bulk_generate" name="bulk_generate" value="1" <?php checked($bulk_generate, '1'); ?>>
                        <label for="bulk_generate"><?php _e('Generate for Images without Alt Text', 'ai-alt-tags'); ?></label>
                        <p><?php _e('Adds alt text to images that don\'t have them. Existing alt text remains unchanged.', 'ai-alt-tags'); ?></p>
                    </div>
                </div>
                <div class="field bulk-field">
                    <div class="label">
                        <label for="bulk_overwrite"><?php _e('Bulk Overwrite', 'ai-alt-tags'); ?></label>
                    </div>
                    <div class="input">
                        <input type="checkbox" id="bulk_overwrite" name="bulk_overwrite" value="1" <?php checked($bulk_overwrite, '1'); ?>>
                        <label for="bulk_overwrite"><?php _e('Overwrite Existing', 'ai-alt-tags'); ?></label>
                        <p><?php _e('Generates new alt text for all images, replacing any existing alt text.', 'ai-alt-tags'); ?></p>
                    </div>
                </div>
                <?php $current_user = wp_get_current_user(); ?>
                <?php if ($current_user->user_login == 'ffsadmin') : ?>
                    <div class="field button-field">
                        <div class="input">
                            <button id="bulk-edit-button" class="wp-core-ui button button-primary custom-button"><?php _e('Bulk Edit', 'ai-alt-tags'); ?></button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div id="batch-ai-progress-wrapper" style="display: none;">
                <div id="batch-ai-progress">
                    <span class="animated-gradient"></span>
                </div>
                <p><strong><?php _e('DO NOT CLOSE THIS WINDOW.', 'ai-alt-tags'); ?></strong><br><?php _e('Processing alt text', 'ai-alt-tags'); ?> <span class="progress-text"></span>% <?php _e('completed...', 'ai-alt-tags'); ?></p>
            </div>
            <hr>
            <p><?php _e('Pro users: For faster batching, use the WP CLI command:', 'ai-alt-tags'); ?></p>
            <ul>
                <li><code>wp ai_alt batch</code></li>
            </ul>
            <div class="button-wrapper" style="display: none;">
                <?php wp_nonce_field('ai_alt_tag_options_nonce', 'ai_alt_tag_options_nonce'); ?>
                <button type="submit" class="wp-core-ui button button-primary save-settings-footer">
                    <?php _e('Save Settings', 'ai-alt-tags'); ?>
                </button>
            </div>
        </div>
    </form>
</div>
<?php
wp_localize_script('ai_alt_tags_admin_script', 'ai_alt_tags', array(
    'ajax_url' => admin_url('admin-ajax.php'),
    'rest_url' => esc_url_raw(add_query_arg(array("rest_route" => "/wp/v2/posts"), home_url())),
    'api_version' => $api_version,
));
?>
<script>
function formatNumberWithCommas(number) {
    return number.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}
fetchTotalImagesProcessed();
function fetchTotalImagesProcessed() {
    jQuery.get('https://boardingai.wpengine.com/?rest_route=/boardingai/v1/total_images_processed')
        .done(function(data) {
            console.log('Success: Total images processed count fetched successfully.');
            console.log('Data: ', data);
            var formattedNumber = formatNumberWithCommas(data);
            jQuery('#total-images-processed-number').html(formattedNumber);
        })
        .fail(function(jqXHR, textStatus, errorThrown) {
            console.error('Error: Failed to fetch total images processed count.');
            console.error('Status: ', textStatus);
            console.error('Error: ', errorThrown);
        });
}
</script>