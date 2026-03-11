<?php
/*
Plugin Name: BoardingAI Alt Text [Release Candidate] 05.01.25
Plugin URI: https://boardingai.wpengine.com
Description: Automatically generate alt text for images with Artificial Intelligence for better accessibility and SEO. Batch process all posts, with WP CLI integration for faster execution.
Version: 1.0.0
Author: BoardingAI
Author URI: https://boardingai.wpengine.com
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: ai-alt-tags
Domain Path: /languages
*/

function ai_alt_tags_load_textdomain() {
    load_plugin_textdomain( 'ai-alt-tags', false, 'boardingai-alt-text-beta-uncommented/languages/' );
}
function ai_alt_tags_set_locale( $locale ) {
    $language = get_option( 'ai_alt_tags_language', 'en' );
    $language_map = [
        'fr' => 'fr_FR',
        'de' => 'de_DE',
        'id' => 'id_ID',
        'ja' => 'ja_JP',
        'ko' => 'ko_KR',
        'pt-BR' => 'pt_BR',
        'es' => 'es_ES',
        'en' => $locale
    ];
    return isset($language_map[$language]) ? $language_map[$language] : $locale;
}
add_filter( 'locale', 'ai_alt_tags_set_locale' );
add_action( 'plugins_loaded', 'ai_alt_tags_load_textdomain' );
add_action('admin_menu', 'ai_alt_tags_add_admin_menu', 99);
function ai_alt_tags_add_admin_menu() {
    add_submenu_page(
        'boardingpack',
        'BoardingAI Alt Text',
        'BoardingAI Alt Text',
        'manage_options',
        'ai-alt-tags',
        'ai_alt_tags__admin_page'
    );
}
function ai_alt_tags__admin_page ()
{
    require 'admin-ui.php';
}
require_once plugin_dir_path(__FILE__) . 'queue-system.php';
function ai_alt_tags__generate_user_id()
{
    $site_url = get_site_url();
    $parsed_url = parse_url($site_url);
    $host = $parsed_url['host'];
    $host_parts = explode('.', $host);
    $base_name = $host_parts[0];
    $base_name = sanitize_title($base_name);
    return $base_name;
}
$user_id = ai_alt_tags__generate_user_id();
global $user_id;
global $debugging;
$debugging = get_option('ai_alt_tags_debugging', '0');

function ai_alt_tags__preserve_post_modified_date($data, $postarr) {
    if (apply_filters('ai_alt_tags_bulk_edit', false)) {
        $original_post = get_post($postarr['ID']);
        if ($original_post) {
            $data['post_modified'] = $original_post->post_modified;
            $data['post_modified_gmt'] = $original_post->post_modified_gmt;
        } else {
            error_log("Failed to retrieve original post data for post ID {$postarr['ID']}");
        }
    }
    return $data;
}

function ai_alt_tags__set_post_content($pid, $post_editing = '0', $automatic_overwrite = '0', $bulk_generate = '0', $bulk_overwrite = '0', $process_featured_images = '0', $uploaded_image_id = null, $is_bulk = '0') {
    global $user_id, $debugging;
    if ($debugging === '1') {
        error_log("Function ai_alt_tags__set_post_content invoked!");
    }

    $post_editing = get_option('ai_alt_tags_post_editing', $post_editing);
    $automatic_overwrite = get_option('ai_alt_tags_automatic_overwrite', $automatic_overwrite);
    $bulk_generate = get_option('ai_alt_tags_bulk_generate', $bulk_generate);
    $bulk_overwrite = get_option('ai_alt_tags_bulk_overwrite', $bulk_overwrite);
    $process_featured_images = get_option('ai_alt_tags_process_featured_images', $process_featured_images);
    $process_media_library = get_option('ai_alt_tags_process_media_library', '0');

    if ($debugging === '1') {
        error_log("post_editing: $post_editing");
        error_log("automatic_overwrite: $automatic_overwrite");
        error_log("bulk_generate: $bulk_generate");
        error_log("bulk_overwrite: $bulk_overwrite");
        error_log("process_featured_images: $process_featured_images");
        error_log("process_media_library: $process_media_library");
    }

    if ($debugging === '1') {
        error_log("is_bulk (outside function): " . ($is_bulk ? "Enabled" : "Disabled"));
    }

    if ($debugging === '1') {
        error_log("Full function parameters: PID={$pid}, post_editing={$post_editing}, automatic_overwrite={$automatic_overwrite}, bulk_generate={$bulk_generate}, bulk_overwrite={$bulk_overwrite}, process_featured_images={$process_featured_images}, uploaded_image_id={$uploaded_image_id}, is_bulk={$is_bulk}");
    }

    if ($uploaded_image_id === null) {
        remove_action('save_post', 'post_saved__set_img_alt_tags_ai');
    }

    static $is_running = false;
    if ($is_running) return;
    $is_running = true;

    $initial_count = get_option('ai_alt_tags_processed_images_count', 0);
    if ($debugging === '1') {
        error_log("Initial count of processed images: $initial_count");
    }

    global $aiSaving;
    global $specific_version;
    global $api_version;

    if ($is_bulk === '1') {
        add_filter('ai_alt_tags_bulk_edit', function() { return true; });
    }

    if (!ai_alt_tags__check_queue_status($user_id)) {
        ai_alt_tags__add_to_queue($user_id);
        return;
    }

    if ($uploaded_image_id === null) {
        if ($debugging === '1') {
            error_log("Function invoked for a single post with ID: $pid");
        }
        if ($aiSaving == $pid) {
            return;
        }
    }

    $api_key = get_option('ai_alt_tags_api_key');
    $api_version = get_option('ai_alt_tags_api_version');
    $hasSettings = !empty($api_key) && !empty($api_version);
    if (!$hasSettings) {
        return false;
    }

    $imageSrcAltVersions = get_post_meta($pid, 'ai_alt_tags_alt_versions', true) ?: [];
    $imageSrcAltVersionsUpdates = [];
    $post = get_post($pid);
    $dom_doc = new DOMDocument();
    if (!empty($post->post_content)) {
        @$dom_doc->loadHTML(mb_convert_encoding($post->post_content, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NODEFDTD);
    }
    $image_tags = $dom_doc->getElementsByTagName('img');
    $changes = 0;
    $thumbnail_id = get_post_thumbnail_id($pid);
    if ($thumbnail_id && $process_featured_images === '1') {
        $src = wp_get_attachment_image_src($thumbnail_id, 'full')[0];
        $alt_text = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
        $featured_image = $dom_doc->createElement('img');
        $featured_image->setAttribute('src', $src);
        $featured_image->setAttribute('alt', $alt_text);
        $image_tags = array_merge([$featured_image], iterator_to_array($image_tags));
        if ($debugging === '1') {
            error_log("Added featured image to the list of image tags");
        }
    }

    $dom_doc_media = new DOMDocument();
    if ($uploaded_image_id !== null) {
        $src = wp_get_attachment_url($uploaded_image_id);
        $alt_text = get_post_meta($uploaded_image_id, '_wp_attachment_image_alt', true);
        $uploaded_image = $dom_doc->createElement('img');
        $uploaded_image->setAttribute('src', $src);
        $uploaded_image->setAttribute('alt', $alt_text);
        $dom_doc->appendChild($uploaded_image);
        $uploaded_image_media = $dom_doc_media->createElement('img');
        $uploaded_image_media->setAttribute('src', $src);
        $uploaded_image_media->setAttribute('alt', $alt_text);
        $dom_doc_media->appendChild($uploaded_image_media);
        if ($debugging === '1') {
            error_log("Added uploaded image to the list of image tags");
        }
    }

    $galleries = get_post_galleries_images($pid);
    foreach ($galleries as $gallery) {
        foreach ($gallery as $src) {
            $attachment_id = attachment_url_to_postid($src);
            $alt_text = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
            if ($post_editing == '0' && $automatic_overwrite == '0' && $bulk_generate == '0' && $bulk_overwrite == '0') {
                continue;
            }
            else if ($bulk_generate == '1' && empty($alt_text)) {
            }
            else if ($bulk_overwrite == '1') {
            }
            else {
                continue;
            }
        }
    }

    $xpath = new DOMXPath($dom_doc);
    $kadence_galleries = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' wp-block-kadence-advancedgallery ')]");
    foreach ($kadence_galleries as $gallery) {
        $images = $gallery->getElementsByTagName('img');
        foreach ($images as $image) {
            $src = $image->getAttribute('src');
            $alt_text = $image->getAttribute('alt');
            $new_image = $dom_doc->createElement('img');
            $new_image->setAttribute('src', $src);
            $new_image->setAttribute('alt', $alt_text);
            $image_tags = array_merge([$new_image], iterator_to_array($image_tags));
            if ($debugging === '1') {
                error_log("Added kadence image to the list of image tags");
            }
        }
    }

    foreach ($image_tags as $index => $image_tag) {
        $src = $image_tag->getAttribute('src');
        $alt = $image_tag->getAttribute('alt');
        if ($debugging === '1') {
            error_log("Image alt text: $alt");
        }
        $image_requirements_check = ai_alt_tags__check_image_requirements($src, $api_version);
        if ($image_requirements_check !== '') {
            if ($debugging === '1') {
                error_log("Image $src does not meet the requirements for the Microsoft Vision API: $image_requirements_check");
            }
            continue;
        }
        if ($debugging === '1') {
            error_log("DEBUG [Post ID: $pid] [Image $index] Image data before processing: " . json_encode(['src' => $src, 'alt' => $alt]));
            error_log("DEBUG [Post ID: $pid] [Image $index] Image source: $src");
        }
        if ($is_bulk) {
            if ($bulk_generate == '1' && empty($alt)) {
                if ($debugging === '1')
                    error_log("DEBUG [Post ID: $pid] [Image $index] Bulk generate enabled, alt text is empty, processing image $src");
            }
            elseif ($bulk_overwrite == '1') {
                if ($debugging === '1')
                    error_log("DEBUG [Post ID: $pid] [Image $index] Bulk overwrite enabled, processing image $src");
            }
            else {
                if ($debugging === '1')
                    error_log("DEBUG [Post ID: $pid] [Image $index] Skipping image $src due to settings");
                continue;
            }
        }
        else {
            if ($post_editing == '1' && empty($alt)) {
                if ($debugging === '1')
                    error_log("DEBUG [Post ID: $pid] [Image $index] Post editing enabled, alt text is empty, processing image $src");
            }
            elseif ($automatic_overwrite == '1') {
                if ($debugging === '1')
                    error_log("DEBUG [Post ID: $pid] [Image $index] Automatic overwrite enabled, processing image $src");
            }
            else {
                if ($debugging === '1')
                    error_log("DEBUG [Post ID: $pid] [Image $index] Skipping image $src due to settings");
                continue;
            }
        }
        $image_data_before = [
            'src' => $src,
            'alt' => $alt,
        ];
        if ($debugging === '1') {
            error_log("INFO [Post ID: $pid] [Image $index] Calling API for image $src");
        }
        if (!isset($imgSrcs[$src])) {
            $imgSrcs[$src] = ai_alt_tags__get_alt($src);
        }
        if ($debugging === '1') {
            error_log("INFO [Post ID: $pid] [Image $index] API response for image $src: " . json_encode($imgSrcs[$src]));
        }
        $image_data_after = [
            'src' => $src,
            'alt' => $imgSrcs[$src],
            'version' => $api_version
        ];
        if ($debugging === '1') {
            error_log("DEBUG [Post ID: $pid] [Image $index] Image data after processing: " . json_encode($image_data_after));
        }
        if (isset($imgSrcs[$src]) && !empty($imgSrcs[$src])) {
            $imageSrcAltVersionsUpdates[$src] = $api_version;
            $image_tag->setAttribute('alt', $imgSrcs[$src]);
            $changes++;
            if ($src === wp_get_attachment_image_src($thumbnail_id, 'full')[0]) {
                update_post_meta($thumbnail_id, '_wp_attachment_image_alt', $imgSrcs[$src]);
                if ($debugging === '1') {
                    error_log("INFO [Post ID: $pid] [Featured Image] Updated alt text in the WordPress database for image $src: " . $imgSrcs[$src]);
                }
            }
            if ($uploaded_image_id !== null && $src === wp_get_attachment_url($uploaded_image_id)) {
                update_post_meta($uploaded_image_id, '_wp_attachment_image_alt', $imgSrcs[$src]);
                if ($debugging === '1') {
                    error_log("INFO [Post ID: $pid] [Uploaded Image] Updated alt text in the WordPress database for image $src: " . $imgSrcs[$src]);
                }
            }
            if ($process_media_library === '1') {
                $attachment_id = attachment_url_to_postid($src);
                if ($attachment_id) {
                    update_post_meta($attachment_id, '_wp_attachment_image_alt', $imgSrcs[$src]);
                    $metadata = wp_get_attachment_metadata($attachment_id);
                    $metadata['image_meta']['_wp_attachment_image_alt'] = $imgSrcs[$src];
                    wp_update_attachment_metadata($attachment_id, $metadata);
                    if ($debugging === '1') {
                        error_log("INFO [Post ID: $pid] [Image $index] Updated alt text in the Media Library for image $src: " . $imgSrcs[$src]);
                    }
                }
            }
            if ($debugging === '1') {
                error_log("INFO [Post ID: $pid] [Image $index] Generated alt text for image $src: " . $imgSrcs[$src]);
            }
        } else {
            if ($debugging === '1') {
                error_log("INFO [Post ID: $pid] [Image $index] Alt text not generated for image $src");
            }
        }
    }
    if ($changes > 0) {
        $html = str_replace(['<html>', '</html>', '<body>', '</body>'], '', $dom_doc->saveHTML());
        // Debugging statement before wp_update_post
        if ($debugging === '1') {
            $is_bulk_edit_active = apply_filters('ai_alt_tags_bulk_edit', false);
            error_log("DEBUG: About to call wp_update_post. Bulk edit filter active: " . ($is_bulk_edit_active ? "Yes" : "No"));
        }
        wp_update_post([
            'ID' => $pid,
            'post_content' => $html
        ]);
        // Debugging statement after wp_update_post
        if ($debugging === '1') {
            error_log("DEBUG: wp_update_post called. Post ID: $pid");
        }
        update_post_meta($pid, 'ai_alt_tags_alt_versions', $imageSrcAltVersionsUpdates);
    }
    if ($is_bulk === '1') {
        remove_filter('ai_alt_tags_bulk_edit', function() { return true; });
    }
    if ($debugging === '1') {
        error_log("INFO [Post ID: $pid] Finished processing post, updated $changes images.");
    }
    $aiSaving = null;
    ai_alt_tags__remove_from_queue($user_id);
    $count = get_option('ai_alt_tags_processed_images_count', 0);
    update_option('ai_alt_tags_processed_images_count', $count + $changes);
    if ($debugging === '1') {
        $final_count = get_option('ai_alt_tags_processed_images_count', 0);
        error_log("Final count of processed images: $final_count");
    }
    return $changes;
}

add_action('wp_ajax_ai_alt_tags_set_post_content', 'ai_alt_tags__set_post_content');

function ai_alt_tags__get_alt($src) {
    global $api_version, $user_id, $debugging;
    if ($debugging === '1') {
        error_log("Function ai_alt_tags__get_alt invoked!");
    }
    if (!ai_alt_tags__check_queue_status($user_id)) {
        ai_alt_tags__add_to_queue($user_id);
        return false;
    }
    $api_key = get_option('ai_alt_tags_api_key');
    $openai_api_key = get_option('ai_alt_tags_openai_api_key');
    $language = get_option('ai_alt_tags_language', 'en');
    $use_gpt4o = get_option('ai_alt_tags_use_gpt4o', '0'); // Check if GPT-4o is enabled
    $hasSettings = !empty($api_key) && !empty($api_version) && !empty($openai_api_key);
    if (!$hasSettings) {
        ai_alt_tags__remove_from_queue($user_id);
        return false;
    }
    if (strpos($src, '://') === 0) {
        $src = home_url($src);
    }

    // Check image requirements for GPT-4o
    if ($use_gpt4o === '1') {
        $gpt4o_check = ai_alt_tags__check_image_requirements($src, 'gpt-4o');
        if ($gpt4o_check === '') {
            if ($debugging === '1') {
                error_log("Using OpenAI API for image: $src");
            }
            // Use OpenAI API for supported formats
            $openai_response = ai_alt_tags__get_openai_alt($src, $openai_api_key, $language);
            if ($openai_response !== false) {
                return $openai_response;
            } else {
                if ($debugging === '1') {
                    error_log("OpenAI API failed for image: $src, falling back to Microsoft Vision API");
                }
            }
        } else {
            if ($debugging === '1') {
                error_log("Image does not meet GPT-4o requirements: $gpt4o_check");
            }
        }
    }

    // Check image requirements for Microsoft Vision API
    $azure_check = ai_alt_tags__check_image_requirements($src, $api_version);
    if ($azure_check === '') {
        if ($debugging === '1') {
            error_log("Using Microsoft Vision API for image: $src");
        }
        // Fall back to Microsoft Vision API
        return ai_alt_tags__get_microsoft_alt($src, $api_key, $api_version, $language);
    } else {
        if ($debugging === '1') {
            error_log("Image does not meet Microsoft Vision API requirements: $azure_check");
        }
    }

    return false; // If neither model can process the image
}

function ai_alt_tags__get_openai_alt($src, $openai_api_key, $language) {
    global $debugging;
    if ($debugging === '1') {
        error_log("Function ai_alt_tags__get_openai_alt invoked!");
    }

    $request_url = 'https://api.openai.com/v1/chat/completions';
    $messages = [
        [
            'role' => 'user',
            'content' => [
                [
                    'type' => 'text',
                    'text' => "Your task is to generate alt text for the provided image. What is in this image?"
                ],
                [
                    'type' => 'image_url',
                    'image_url' => [
                        'url' => $src
                    ]
                ]
            ]
        ]
    ];

    if ($debugging === '1') {
        error_log("Request payload: " . json_encode([
            'model' => 'gpt-4o',
            'messages' => $messages,
            'max_tokens' => 300,
            'temperature' => 0,
        ]));
    }

    $response = wp_remote_post($request_url, [
        'headers' => [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $openai_api_key,
        ],
        'body' => json_encode([
            'model' => 'gpt-4o',
            'messages' => $messages,
            'max_tokens' => 300,
            'temperature' => 0,
        ]),
        'timeout' => 60, // Increased timeout limit
    ]);

    if (is_wp_error($response)) {
        if ($debugging === '1') {
            error_log("Error calling OpenAI API: " . $response->get_error_message());
        }
        return false;
    }

    $result = json_decode(wp_remote_retrieve_body($response), true);

    if ($debugging === '1') {
        error_log("OpenAI API response: " . json_encode($result));
    }

    if (isset($result['choices'][0]['message']['content'])) {
        return $result['choices'][0]['message']['content'];
    } else {
        if ($debugging === '1') {
            error_log("Error: OpenAI API response does not contain the expected 'choices[0].message.content' key.");
            error_log("API response: " . json_encode($result));
            error_log('Image Source: ' . $src);
        }
        return false;
    }
}




function ai_alt_tags__get_microsoft_alt($src, $api_key, $api_version, $language) {
    global $debugging;
    if ($debugging === '1') {
        error_log("Function ai_alt_tags__get_microsoft_alt invoked!");
    }

    $additional_languages = ['de', 'fr', 'ko', 'id', 'pt-BR'];
    $use_tags_visual_feature = in_array($language, $additional_languages);

    if ($api_version === 'v3.2') {
        $visual_features = $use_tags_visual_feature ? 'Tags' : 'Description';
        $request_url = 'https://auto-alt-text.cognitiveservices.azure.com/vision/v3.2/analyze?visualFeatures=' . $visual_features . '&language=' . $language . '&model-version=latest';
    } else {
        $request_url = 'https://auto-alt-text.cognitiveservices.azure.com/computervision/imageanalysis:analyze?api-version=2024-02-01&features=caption&language=' . $language . '&gender-neutral-caption=false';
    }

    $response = wp_remote_post($request_url, [
        'headers' => [
            'Content-Type' => 'application/json',
            'Ocp-Apim-Subscription-Key' => $api_key,
        ],
        'body' => json_encode(['url' => $src]),
    ]);

    if (is_wp_error($response)) {
        if ($debugging === '1') {
            error_log("Error calling Microsoft Vision API: " . $response->get_error_message());
        }
        return false;
    }

    $result = json_decode(wp_remote_retrieve_body($response), true);

    if (isset($result['error'])) {
        $error_code = $result['error']['code'];
        switch ($error_code) {
            case 'InvalidRequest':
                if ($debugging === '1') {
                    error_log("Invalid request error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Invalid request error occurred.', 'ai-alt-tags');
            case 'InvalidImageUrl':
                if ($debugging === '1') {
                    error_log("Invalid image URL error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Invalid image URL error occurred.', 'ai-alt-tags');
            case 'InvalidImageSize':
                if ($debugging === '1') {
                    error_log("Invalid image size error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Invalid image size error occurred.', 'ai-alt-tags');
            case 'NotSupportedVisualFeature':
                if ($debugging === '1') {
                    error_log("Not supported visual feature error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Not supported visual feature error occurred.', 'ai-alt-tags');
            case 'InvalidImageFormat':
                if ($debugging === '1') {
                    error_log("Invalid image format error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Invalid image format error occurred.', 'ai-alt-tags');
            case 'NotSupportedImage':
                if ($debugging === '1') {
                    error_log("Unsupported image error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Unsupported image error occurred.', 'ai-alt-tags');
            case 'NotSupportedLanguage':
                if ($debugging === '1') {
                    error_log("Unsupported language error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Unsupported language error occurred.', 'ai-alt-tags');
            case 'BadArgument':
                if ($debugging === '1') {
                    error_log("Bad argument error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Bad argument error occurred.', 'ai-alt-tags');
            case 'Timeout':
                if ($debugging === '1') {
                    error_log("Timeout error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Timeout error occurred.', 'ai-alt-tags');
            case 'InternalServerError':
                if ($debugging === '1') {
                    error_log("Internal server error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('Internal server error occurred.', 'ai-alt-tags');
            default:
                if ($debugging === '1') {
                    error_log("Unknown error from Microsoft Vision API: " . $result['error']['message']);
                }
                return __('An unknown error occurred.', 'ai-alt-tags');
        }
    }

    if ($api_version === 'v3.2') {
        if ($use_tags_visual_feature) {
            if (isset($result['tags']) && is_array($result['tags'])) {
                $tags = array_map(function ($tag) {
                    return $tag['name'];
                }, $result['tags']);
                return implode(', ', $tags);
            } else {
                if ($debugging === '1') {
                    error_log("Error: Microsoft Vision API v3.2 response does not contain the expected 'tags' key.");
                    error_log("API response: " . json_encode($result));
                    error_log('Image Source: ' . $src);
                }
                return false;
            }
        } else {
            if (isset($result['description']['captions'][0]['text'])) {
                return $result['description']['captions'][0]['text'];
            } else {
                if ($debugging === '1') {
                    error_log("Error: Microsoft Vision API v3.2 response does not contain the expected 'description.captions[0].text' key.");
                    error_log("API response: " . json_encode($result));
                    error_log('Image Source: ' . $src);
                }
                return false;
            }
        }
    } else {
        if (isset($result['captionResult']['text'])) {
            return $result['captionResult']['text'];
        } else {
            if ($debugging === '1') {
                error_log("Error: Microsoft Vision API v4.0 response does not contain the expected 'captionResult' key.");
                error_log("API response: " . json_encode($result));
                error_log('Image Source: ' . $src);
            }
            return false;
        }
    }
}

function ai_alt_tags__check_image_requirements($src, $api_version) {
    global $debugging;
    if ($debugging === '1') {
        error_log("Function ai_alt_tags__check_image_requirements invoked!");
    }

    $upload_dir = wp_upload_dir();
    $image_path = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $src);
    if ($debugging === '1') {
        error_log('Image URL: ' . $src);
        error_log('Image path: ' . $image_path);
    }

    $in_media_library = attachment_url_to_postid($image_path);
    if (! $in_media_library) {
        return '';
    }

    $image_info = wp_getimagesize($image_path);
    if ($image_info === false) {
        return __('Unable to get image details', 'ai-alt-tags');
    }

    list($width, $height, $type) = $image_info;
    $filesize = wp_filesize($image_path);
    $image_types = [
        IMAGETYPE_GIF => 'GIF',
        IMAGETYPE_JPEG => 'JPEG',
        IMAGETYPE_PNG => 'PNG',
        IMAGETYPE_SWF => 'SWF',
        IMAGETYPE_PSD => 'PSD',
        IMAGETYPE_BMP => 'BMP',
        IMAGETYPE_TIFF_II => 'TIFF_II',
        IMAGETYPE_TIFF_MM => 'TIFF_MM',
        IMAGETYPE_JPC => 'JPC',
        IMAGETYPE_JP2 => 'JP2',
        IMAGETYPE_JPX => 'JPX',
        IMAGETYPE_JB2 => 'JB2',
        IMAGETYPE_SWC => 'SWC',
        IMAGETYPE_IFF => 'IFF',
        IMAGETYPE_WBMP => 'WBMP',
        IMAGETYPE_XBM => 'XBM',
        IMAGETYPE_ICO => 'ICO',
        IMAGETYPE_WEBP => 'WEBP',
    ];
    $image_type = isset($image_types[$type]) ? $image_types[$type] : 'Unknown';
    if ($debugging === '1') {
        error_log("Image source: $src, width: $width, height: $height, type: $image_type, file size: $filesize bytes");
    }

    // Define the supported file types for each model
    $gpt4o_supported_types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
    $azure_supported_types_v4 = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP, IMAGETYPE_ICO, IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM];
    $azure_supported_types_v3_2 = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP];

    $max_filesize_gpt4o = 20 * 1024 * 1024; // 20MB for GPT-4o
    $max_filesize_azure = $api_version === 'v4.0' ? 20 * 1024 * 1024 : 4 * 1024 * 1024; // 20MB for Azure v4.0, 4MB for Azure v3.2

    // Check if the image is supported by GPT-4o
    if (in_array($type, $gpt4o_supported_types)) {
        if ($filesize > $max_filesize_gpt4o) {
            return __('Image filesize exceeds the maximum allowed size for GPT-4o', 'ai-alt-tags');
        }
        return ''; // Image is supported by GPT-4o
    }

    // Check if the image is supported by Microsoft Azure
    $azure_supported_types = $api_version === 'v4.0' ? $azure_supported_types_v4 : $azure_supported_types_v3_2;
    if (in_array($type, $azure_supported_types)) {
        if ($filesize > $max_filesize_azure) {
            return __('Image filesize exceeds the maximum allowed size for Microsoft Azure', 'ai-alt-tags');
        }
        if ($width < 50 || $height < 50 || $width > 16000 || $height > 16000) {
            return __('Image dimensions are outside the allowed range for Microsoft Azure', 'ai-alt-tags');
        }
        return ''; // Image is supported by Microsoft Azure
    }

    return __('Image type is not supported by either GPT-4o or Microsoft Azure', 'ai-alt-tags');
}

function post_ajax__set_img_alt_tags_ai()
{
    global $user_id, $debugging;
    if ($debugging === '1') {
        error_log("Function post_ajax__set_img_alt_tags_ai invoked!");
    }
    if (isset($_POST['pid'])) {
        $post_ids = $_POST['pid'];
        $valid_post_ids = array_filter($post_ids, 'is_numeric');
        $valid_post_ids = array_map('intval', $valid_post_ids);
        $valid_post_ids = array_unique($valid_post_ids);
        $post_editing = get_option('post_editing', '0');
        $automatic_overwrite = get_option('automatic_overwrite', '0');
        $bulk_generate = get_option('bulk_generate', '0');
        $bulk_overwrite = get_option('bulk_overwrite', '0');
        $process_featured_images = '0';
        $uploaded_image_id = null;
        ai_alt_tags__add_to_queue($user_id);
        foreach ($valid_post_ids as $post_id) {
            if (ai_alt_tags__check_queue_status($user_id)) {
                remove_action('save_post', 'post_saved__set_img_alt_tags_ai');
                ai_alt_tags__set_post_content($post_id, $post_editing, $automatic_overwrite, $bulk_generate, $bulk_overwrite, $process_featured_images, $uploaded_image_id, 1);
                add_action('save_post', 'post_saved__set_img_alt_tags_ai');
                ai_alt_tags__remove_from_queue($user_id);
            }
        }
        return wp_send_json(count($valid_post_ids));
    }
    return wp_send_json_error();
}
function post_saved__set_img_alt_tags_ai($pid)
{
    global $user_id, $debugging;
    if ($debugging === '1') {
        error_log("Function post_saved__set_img_alt_tags_ai invoked!");
    }
    if (wp_is_post_revision($pid)) {
        return;
    }
    if (!ai_alt_tags__check_queue_status($user_id)) {
        ai_alt_tags__add_to_queue($user_id);
    }
    $post_editing = get_option('ai_alt_tags_post_editing', '1');
    $batch_processing = get_option('ai_alt_tags_batch_processing', 'default');
    $changes = remove_action('save_post', 'post_saved__set_img_alt_tags_ai');
    ai_alt_tags__set_post_content($pid, $batch_processing, 0);
    add_action('save_post', 'post_saved__set_img_alt_tags_ai');
    if ($debugging === '1') {
        error_log("remove_action('save_post', 'post_saved__set_img_alt_tags_ai');
        ai_alt_tags__set_post_content() returned with changes: $changes");
    }
    add_action('save_post', 'post_saved__set_img_alt_tags_ai');
    if ($changes > 0) {
        wp_cache_flush();
        $count = get_option('ai_alt_tags_processed_images_count', 0);
        $new_count = $count + $changes;
        update_option('ai_alt_tags_processed_images_count', $new_count);
        if ($debugging === '1') {
            error_log("Updated count of processed images: $new_count");
        }
    }
    ai_alt_tags__remove_from_queue($user_id);
}
add_action( 'wp_ajax_ai_alt_tag', 'post_ajax__set_img_alt_tags_ai');
add_action('wp_ajax_ai_alt_tag', function() {
    error_log(print_r($_POST, true));
    $pid = isset($_POST['pid']) ? $_POST['pid'] : null;
    error_log("AJAX Callback hit!");
    $is_bulk = isset($_POST['is_bulk']) ? intval($_POST['is_bulk']) : 0;
    error_log("is_bulk (in AJAX callback): " . ($is_bulk ? "Enabled" : "Disabled"));
    error_log("Full _POST data: " . print_r($_POST, true));
    $post_editing = get_option('ai_alt_tags_post_editing', '0');
    $automatic_overwrite = get_option('ai_alt_tags_automatic_overwrite', '0');
    $bulk_generate = get_option('ai_alt_tags_bulk_generate', '0');
    $bulk_overwrite = get_option('ai_alt_tags_bulk_overwrite', '0');
    remove_action('save_post', 'post_saved__set_img_alt_tags_ai');
    ai_alt_tags__set_post_content($pid, $post_editing, $automatic_overwrite, $bulk_generate, $bulk_overwrite, null, null, $is_bulk);
    add_action('save_post', 'post_saved__set_img_alt_tags_ai');
    wp_send_json_success();
});
add_action('save_post', 'post_saved__set_img_alt_tags_ai');
if (class_exists('WP_CLI')) {
    class aiAltTagCli extends WP_CLI_Command {
        public function batch() {
            global $user_id, $debugging;
            if ($debugging === '1') {
                error_log("Function batch() invoked!");
            }
            $post_editing = get_option('post_editing', '0');
            $automatic_overwrite = get_option('automatic_overwrite', '0');
            $bulk_generate = get_option('bulk_generate', '0');
            $bulk_overwrite = get_option('bulk_overwrite', '0');
            if (ai_alt_tags__check_queue_status($user_id)) {
                $posts = get_posts( [
                    'post_type'      => 'post',
                    'fields'         => 'ids',
                    'posts_per_page' => -1
                ] );
                $total_posts = wp_count_posts()->publish;
                $total_images = 0;
                error_log("INFO Total posts to be processed: $total_posts");
                $api_key = get_option('ai_alt_tags_api_key');
                $api_version = get_option('ai_alt_tags_api_version');
                $language = get_option('ai_alt_tags_language', 'en');
                error_log("DEBUG Current settings: API Key=$api_key, API Version=$api_version, Post Editing=$post_editing, Bulk Generate=$bulk_generate, Bulk Overwrite=$bulk_overwrite, Language=$language");
                error_log("INFO Processing alt tags for all posts...");
                $progress = \WP_CLI\Utils\make_progress_bar('Setting alt tags in ' . $total_posts . ' post\'s content...', $total_posts);
                remove_action('save_post', 'post_saved__set_img_alt_tags_ai');
                ai_alt_tags__set_post_content($posts, $post_editing, $automatic_overwrite, $bulk_generate, $bulk_overwrite);
                add_action('save_post', 'post_saved__set_img_alt_tags_ai');
                $progress->finish();
                error_log("INFO Total images to be processed: $total_images");
                ai_alt_tags__remove_from_queue($user_id);
            } else {
                ai_alt_tags__add_to_queue($user_id);
            }
        }
    }
    if (class_exists('WP_CLI_Command')) {
        WP_CLI::add_command('ai_alt', 'aiAltTagCli');
    }
}
register_activation_hook(__FILE__, 'set_azure_language_to_site_language');
function set_azure_language_to_site_language() {
    $locale = get_locale();
    $azure_language = map_locale_to_azure_language($locale);
    update_option('ai_alt_tags_language', $azure_language);
}
add_action('update_option_WPLANG', 'update_azure_language_when_site_language_is_updated', 10, 2);
function update_azure_language_when_site_language_is_updated($old_value, $value) {
    $azure_language = map_locale_to_azure_language($value);
    update_option('ai_alt_tags_language', $azure_language);
}
function map_locale_to_azure_language($locale) {
    $locale_map = [
        'fr_FR' => 'fr',
        'de_DE' => 'de',
        'id_ID' => 'id',
        'ja_JP' => 'ja',
        'ko_KR' => 'ko',
        'pt_BR' => 'pt-BR',
        'es_ES' => 'es',
        'en_US' => 'en'
    ];
    return isset($locale_map[$locale]) ? $locale_map[$locale] : 'en';
}
function ai_alt_tags_enqueue_scripts($hook) {
    global $user_id, $debugging;
    if ($debugging === '1') {
        error_log("Function ai_alt_tags_enqueue_scripts invoked!");
    }
    if ('upload.php' === $hook) {
        wp_enqueue_script('ai-alt-tags-media-library', plugins_url('media-library.js', __FILE__), array('jquery'), '1.0', true);
        wp_localize_script('ai-alt-tags-media-library', 'aiAltTagsBulkEdit', array(
            'buttonText' => __('Bulk Edit Alt Text', 'ai-alt-tags'),
            'nonce' => wp_create_nonce('ai_alt_tags_bulk_edit_media_library'),
        ));
    }
    if ('boardingpack_page_ai-alt-tags' === $hook || 'upload.php' === $hook) { 
        wp_enqueue_script('ai_alt_tags_admin_script', plugins_url('admin-script.js', __FILE__), array('jquery'), '1.0', true);
        require_once plugin_dir_path(__FILE__) . 'queue-system.php';
        wp_localize_script('ai_alt_tags_admin_script', 'aiAltTags', array(
            'userId' => $user_id,
        ));
    }
    if ($hook == 'post-new.php' || $hook == 'post.php') {
        if (ai_alt_tags_is_block_editor()) {
            wp_enqueue_script('ai_alt_tags_meta_box_script', plugins_url('meta-box.js', __FILE__), array('jquery'), '1.0', true);
            require_once plugin_dir_path(__FILE__) . 'queue-system.php';
            wp_localize_script('ai_alt_tags_meta_box_script', 'aiAltTags', array(
                'userId' => $user_id,
                'nonce' => wp_create_nonce('ai_alt_tags_nonce'),
            ));
            add_action('wp_ajax_refresh_meta_box', 'refresh_meta_box');
        }
    }
}
add_action('admin_enqueue_scripts', 'ai_alt_tags_enqueue_scripts');
function ai_alt_tags_is_block_editor() {
    $current_screen = get_current_screen();
    return method_exists($current_screen, 'is_block_editor') && $current_screen->is_block_editor();
}
function refresh_meta_box() {
    check_ajax_referer('ai_alt_tags_nonce', 'nonce');
    if (isset($_POST['postId'])) {
        $post = get_post($_POST['postId']);
        ob_start();
        ai_alt_tags_meta_box_html($post);
        $meta_box_content = ob_get_clean();
        echo $meta_box_content;
    }
    wp_die();
}
add_action('wp_ajax_refresh_meta_box', 'refresh_meta_box');
function ai_alt_tags_add_meta_box() {
    $logo_url = plugins_url('assets/boardingai-alt-text-logo.png', __FILE__);
    $title = '<img src="' . esc_url($logo_url) . '" alt="Logo" style="height: 20px; vertical-align: middle;">';
    foreach ( ['post', 'page'] as $post_type ) {
        add_meta_box(
            'ai_alt_tags_meta_box',
            $title,
            'ai_alt_tags_meta_box_html',
            $post_type,
            'side',
            'high'
        );
    }
}
add_action('add_meta_boxes', 'ai_alt_tags_add_meta_box');
function ai_alt_tags_meta_box_html($post) {
    $thumbnail_id = get_post_thumbnail_id($post->ID);
    if ($thumbnail_id) {
        $src = wp_get_attachment_image_src($thumbnail_id, 'full')[0];
        $alt_text = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
        echo '<div style="display: flex; align-items: center; margin-bottom: 10px;">';
        echo '<img src="' . esc_url($src) . '" style="max-width: 50px; height: auto; margin-right: 10px;">';
        echo '<p style="margin: 0;">' . esc_html($alt_text) . '</p>';
        echo '</div>';
    }
    $post_content = $post->post_content;
    if (!empty($post_content)) {
        $dom = new DOMDocument();
        @$dom->loadHTML(mb_convert_encoding($post_content, 'HTML-ENTITIES', 'UTF-8'));
        $images = $dom->getElementsByTagName('img');
        foreach ($images as $img) {
            $img_url = $img->getAttribute('src');
            $alt_text = $img->getAttribute('alt');
            echo '<div style="display: flex; align-items: center; margin-bottom: 10px;">';
            echo '<img src="' . esc_url($img_url) . '" style="max-width: 50px; height: auto; margin-right: 10px;">';
            echo '<p style="margin: 0;">' . esc_html($alt_text) . '</p>';
            echo '</div>';
        }
    }
}
function enqueue_admin_stylesheet() {
    wp_enqueue_style('admin-stylesheet', plugins_url('admin-stylesheet.css', __FILE__));
}
add_action('admin_enqueue_scripts', 'enqueue_admin_stylesheet');
add_action('add_attachment', 'process_uploaded_file');
function process_uploaded_file($image_id) {
    error_log('process_uploaded_file called');
    global $debugging;

    $process_media_library = get_option('ai_alt_tags_process_media_library');

    if ($debugging === '1') {
        error_log("ai_alt_tags_process_media_library: $process_media_library");
        error_log("Uploaded image ID: $image_id");
    }

    if ($process_media_library === '1') {
        $result = ai_alt_tags__set_post_content(null, '0', '0', '0', '0', '0', $image_id, false);

        if ($debugging === '1') {
            error_log("ai_alt_tags__set_post_content result: $result");
        }
    }
}
function ai_alt_tags_bulk_edit_media_library() {
    check_ajax_referer('ai_alt_tags_bulk_edit_media_library');
    $images = get_posts(array(
        'post_type' => 'attachment',
        'post_status' => 'any',
        'posts_per_page' => -1,
        'post_mime_type' => 'image'
    ));
    error_log('Fetched ' . count($images) . ' images from the Media Library');
    foreach ($images as $index => $image) {
        error_log('Processing image ' . ($index + 1) . ' with ID ' . $image->ID);
        $result = ai_alt_tags__set_post_content($image->ID, '0', '0', '1', '0', '0', null, true);
        error_log('ai_alt_tags__set_post_content result: ' . $result);
    }
    wp_send_json_success(array(
        'message' => __('Bulk edit process completed.', 'ai-alt-tags'),
    ));
}
add_action('wp_ajax_ai_alt_tags_bulk_edit_media_library', 'ai_alt_tags_bulk_edit_media_library');
global $original_pingback_setting;
$original_pingback_setting = null;
add_action('pre_post_update', 'store_original_pingback_status', 10, 2);
function store_original_pingback_status($post_ID, $data) {
    $current_ping_status = get_post_meta($post_ID, '_ping_status', true);
    update_post_meta($post_ID, '_original_ping_status', $current_ping_status);
}
add_action('post_updated', 'restore_original_pingback_status', 10, 3);
function restore_original_pingback_status($post_ID, $post_after, $post_before) {
    $original_ping_status = get_post_meta($post_ID, '_original_ping_status', true);
    if ($original_ping_status) {
        update_post_meta($post_ID, '_ping_status', $original_ping_status);
        delete_post_meta($post_ID, '_original_ping_status');
    }
}
add_action('transition_post_status', function($new_status, $old_status, $post) {
    global $original_pingback_setting;
    if ($new_status === 'publish') {
        if (is_null($original_pingback_setting) && get_option('default_pingback_flag') !== 'closed') {
            $original_pingback_setting = get_option('default_pingback_flag');
        }
        update_option('default_pingback_flag', 'closed');
    }
    elseif ($old_status === 'publish' && $new_status !== 'publish') {
        if (!is_null($original_pingback_setting)) {
            update_option('default_pingback_flag', $original_pingback_setting);
            $original_pingback_setting = null;
        }
    }
}, 10, 3);
add_action('wp_ajax_disable_notifications', 'disable_notifications');
function disable_notifications() {
    add_filter('wp_mail', '__return_false', PHP_INT_MAX);
    add_filter('pre_ping', '__return_empty_array', PHP_INT_MAX);
    add_filter('pingback_url', '__return_empty_string', PHP_INT_MAX);
    error_log("wp_mail function and pingbacks have been disabled");
    wp_send_json_success();
    wp_die();
}
add_action('wp_ajax_enable_notifications', 'enable_notifications');
function enable_notifications() {
    remove_filter('wp_mail', '__return_false', PHP_INT_MAX);
    remove_filter('pre_ping', '__return_empty_array', PHP_INT_MAX);
    remove_filter('pingback_url', '__return_empty_string', PHP_INT_MAX);
    global $original_pingback_setting;
    if (!is_null($original_pingback_setting)) {
        update_option('default_pingback_flag', $original_pingback_setting);
        $original_pingback_setting = null;
    }
    error_log("wp_mail function and pingbacks have been re-enabled");
    wp_send_json_success();
    wp_die();
}
add_filter('xmlrpc_methods', 'disable_xmlrpc_pingback');
function disable_xmlrpc_pingback($methods) {
    unset($methods['pingback.ping']);
    return $methods;
}