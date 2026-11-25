<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Verifies whether the current post or the post with the provided id has any restrictions in place
 *
 * @param int $post_id
 *
 * @return bool
 *
 */
function pms_is_post_restricted( $post_id = null ) {

    global $post, $pms_show_content, $pms_is_post_restricted_arr, $pms_restriction_check_only;

    if( empty( $post_id ) ){

        if( !empty( $post->ID ) )
            $post_id = $post->ID;
        else
            return false;

    }

    if( is_array( $post_id ) )
        $post_id = null;

    /**
     * If we have a cached result, return it
     */
    if( isset( $pms_is_post_restricted_arr[$post_id] ) )
        return $pms_is_post_restricted_arr[$post_id];

    $post_obj = $post;

    if( ! is_null( $post_id ) )
        $post_obj = get_post( $post_id );

    /**
     * This filter was added in order to take advantage of the existing functions that hook to the_content
     * and check to see if the post is restricted or not.
     *
     * We don't need the returned value, just the value of the global $pms_show_content, which is modified
     * in the functions mentioned above
     *
     * $pms_restriction_check_only tells the plugin's message functions to return nothing, so the restriction
     * message and the post preview are not built for a result that is thrown away
     *
     */
    $was_check_only             = $pms_restriction_check_only;
    $pms_restriction_check_only = true;

    try {
        $t = apply_filters( 'pms_post_restricted_check', '', $post_obj );
    } finally {
        $pms_restriction_check_only = $was_check_only;
    }

    /**
     * Cache the result for further usage
     */
    if( $pms_show_content === false )
        $pms_is_post_restricted_arr[$post_id] = true;
    elseif ( $pms_show_content === true )
        $pms_is_post_restricted_arr[$post_id] = false;
    else {
        $restricted_term = pms_get_post_restricted_term( $post_id );
        $pms_is_post_restricted_arr[$post_id] = ( ! empty( $restricted_term ) );
    }

    // Return
    return $pms_is_post_restricted_arr[$post_id];

}


/**
 * Forgets the restriction results and the restricted-post lists kept for this request.
 *
 * They belong to one visitor in one state. They are dropped when the current user changes, when a subscription
 * changes, and before the restricted-post list of a visitor type is built, because that build checks posts as
 * several users in one process.
 */
function pms_reset_restriction_result_caches() {

    global $pms_is_post_restricted_arr, $pms_is_term_restricted_arr, $pms_restricted_post_lists;

    $pms_is_post_restricted_arr = array();
    $pms_is_term_restricted_arr = array();
    $pms_restricted_post_lists  = array();

}
add_action( 'set_current_user', 'pms_reset_restriction_result_caches' );
add_action( 'pms_member_subscription_insert', 'pms_reset_restriction_result_caches' );
add_action( 'pms_member_subscription_update', 'pms_reset_restriction_result_caches' );
add_action( 'pms_member_subscription_delete', 'pms_reset_restriction_result_caches' );


/**
 * Verifies whether a post has direct content restriction rules set on itself
 *
 * @param int $post_id
 *
 * @return bool
 *
 */
function pms_post_has_direct_restrictions( $post_id = 0 ) {

    if ( empty( $post_id ) )
        return false;

    $user_status            = get_post_meta( $post_id, 'pms-content-restrict-user-status', true );
    $subscription_plans     = get_post_meta( $post_id, 'pms-content-restrict-subscription-plan' );
    $all_subscription_plans = get_post_meta( $post_id, 'pms-content-restrict-all-subscription-plans', true );

    return ( ! empty( $user_status ) || ! empty( $subscription_plans ) || ! empty( $all_subscription_plans ) );

}


/**
 * Verifies whether a post has direct subscription-plan-based restrictions set on itself
 *
 * @param int $post_id
 *
 * @return bool
 *
 */
function pms_post_has_direct_subscription_restrictions( $post_id = 0 ) {

    if ( empty( $post_id ) )
        return false;

    $subscription_plans     = get_post_meta( $post_id, 'pms-content-restrict-subscription-plan' );
    $all_subscription_plans = get_post_meta( $post_id, 'pms-content-restrict-all-subscription-plans', true );

    return ( ! empty( $subscription_plans ) || ! empty( $all_subscription_plans ) );

}


/**
 * Returns the restriction message added by the admin in the settings page or a default message if the first one is missing
 *
 * @param string $type      - whether the message is for logged out users or non-members
 * @param int    $post_id   - optional, the id of the current post
 *
 * @return string
 *
 */
function pms_get_restriction_content_message( $type = '', $post_id = 0 ) {

    $settings = get_option( 'pms_content_restriction_settings' );
    $message  = '';

    // Set the default message from the Settings page
    if( $type == 'logged_out' ){
        $message = isset( $settings['logged_out']) ? $settings['logged_out'] : __( 'You do not have access to this content. You need to create an account.', 'paid-member-subscriptions' );
    } elseif( $type == 'non_members' ){
        $message = isset( $settings['non_members']) ? $settings['non_members'] : __( 'You do not have access to this content. You need the proper subscription.', 'paid-member-subscriptions' );
    } else{
        $message = apply_filters('pms_get_restriction_content_message_default', $message, $type, $settings);
    }

    // Overwrite if there is a custom message set for the post
    $custom_message_enabled = get_post_meta( $post_id, 'pms-content-restrict-messages-enabled', true );

    if( ! empty( $post_id ) && ! empty( $custom_message_enabled ) ) {

        $custom_message = get_post_meta( $post_id, 'pms-content-restrict-message-' . $type, true );

        if( ! empty( $custom_message ) )
            $message = $custom_message;

    }

    /**
     * Autoembed unlinked URLs
     *
     */
    global $wp_embed;
    $message = $wp_embed->autoembed( $message );

    // Allow iframes in the body of the restriction message
    add_filter( 'wp_kses_allowed_html', 'pms_wp_kses_allowed_html_iframe', 10, 2 );

    $message = wp_kses_post( $message );

    // Remove our iframe allowed html filter, so that other parth of the execution
    // are not affected
    remove_filter( 'wp_kses_allowed_html', 'pms_wp_kses_allowed_html_iframe', 10, 2 );

    return apply_filters( 'pms_content_restriction_message', $message, $type, $post_id );

}


/**
 * Returns the restriction message with any tags processed
 *
 * @param string $type
 * @param int    $user_ID
 * @param int    $post_id - optional
 *
 * @return string
 *
 */
function pms_process_restriction_content_message( $type, $user_ID, $post_id = 0 ) {

    global $pms_restriction_check_only;

    if( ! empty( $pms_restriction_check_only ) )
        return '';

    $message    = pms_get_restriction_content_message( $type, $post_id );
    $user_info  = get_userdata( $user_ID );

    if( class_exists( 'PMS_Merge_Tags' ) )
        $message = PMS_Merge_Tags::process_merge_tags( $message, $user_info, '' );

    return $message;
}


/**
 * Return the restriction message to be displayed to the user. If the current post is not restricted / it was not checked
 * to see if it is restricted an empty string is returned
 *
 * @param int $post_id
 *
 * @return string
 *
 */
function pms_get_restricted_post_message( $post_id = 0 ) {

    global $post, $user_ID, $pms_show_content;

    $post_obj = $post;

    if( ! empty( $post_id ) )
        $post_obj = get_post( $post_id );

    $target_post_id = 0;

    if( isset( $post_obj->ID ) )
        $target_post_id = $post_obj->ID;

    if ( ! pms_post_has_direct_restrictions( $target_post_id ) ) {
        $restricted_term = pms_get_post_restricted_term( $target_post_id );

        if ( ! empty( $restricted_term ) )
            return pms_get_restricted_term_message( $restricted_term );
    }

    if( ! is_user_logged_in() )
        $message_type = 'logged_out';
    else
        $message_type = 'non_members';

    /**
     * Filter the message type for which to get the restriction message
     *
     * @param string $message_type
     * @param int    $post_id
     * @param int    $user_ID
     *
     */
    $message_type = apply_filters( 'pms_get_restricted_post_message_type', $message_type, $target_post_id, $user_ID );

    $message = pms_process_restriction_content_message( $message_type, $user_ID, $target_post_id );

    /**
     * Filter the restriction message before returning it
     *
     * @param string $message   - the custom message set by the admin in the Messages tab of the Settings page. If no messages are set there a default is returned
     * @param string $content   - the content of the current $post_obj object
     * @param WP_Post $post_obj - the current post object
     * @param int $user_ID      - the current user id
     *
     */
    global $wp_filter;
    if ( ! isset( $wp_filter[ 'pms_restriction_message_' . $message_type ] ) ) { // we should prevent this from calling itself to not enter a infinite loop. The post preview was called on this and if it was a restrict shortcode in it it would crash
        $message = apply_filters( 'pms_restriction_message_' . $message_type, $message, !empty( $post_obj->post_content ) ? $post_obj->post_content : '', $post_obj, $user_ID );
    }

    return do_shortcode( $message );

}


/**
 * Verifies whether the current term or provided term has any restrictions in place
 *
 * @param WP_Term|int|null $term
 *
 * @return bool
 *
 */
function pms_is_term_restricted( $term = null ) {

    global $pms_is_term_restricted_arr;

    if ( empty( $term ) ) {
        $term = get_queried_object();
    }

    if ( is_numeric( $term ) ) {
        $term = get_term( (int) $term );
    }

    if ( empty( $term ) || empty( $term->term_id ) ) {
        return false;
    }

    if ( isset( $pms_is_term_restricted_arr[ $term->term_id ] ) ) {
        return $pms_is_term_restricted_arr[ $term->term_id ];
    }

    if ( current_user_can( 'manage_options' ) || current_user_can( apply_filters( 'pms_content_restriction_capability', 'pms_bypass_content_restriction' ) ) ) {
        $pms_is_term_restricted_arr[ $term->term_id ] = false;
        return false;
    }

    $user_status             = get_term_meta( $term->term_id, 'pms-content-restrict-user-status', true );
    $term_subscription_plans = get_term_meta( $term->term_id, 'pms-content-restrict-subscription-plan' );
    $all_subscription_plans  = get_term_meta( $term->term_id, 'pms-content-restrict-all-subscription-plans', true );

    if ( ( ! empty( $term_subscription_plans ) || ! empty( $all_subscription_plans ) ) && is_user_logged_in() ) {

        if ( $all_subscription_plans == 'all' && pms_is_member() ) {
            $pms_is_term_restricted_arr[ $term->term_id ] = false;
            return false;
        } elseif ( pms_is_member( get_current_user_id(), $term_subscription_plans ) ) {
            $pms_is_term_restricted_arr[ $term->term_id ] = false;
            return false;
        } else {
            $pms_is_term_restricted_arr[ $term->term_id ] = true;
            return true;
        }

    } elseif ( ( ! empty( $user_status ) && $user_status == 'loggedin' ) || ! empty( $term_subscription_plans ) ) {

        if ( ! is_user_logged_in() ) {
            $pms_is_term_restricted_arr[ $term->term_id ] = true;
            return true;
        }

    }

    $pms_is_term_restricted_arr[ $term->term_id ] = false;

    return false;

}


/**
 * Returns the restriction message for a taxonomy term archive
 *
 * @param WP_Term|int|null $term
 *
 * @return string
 *
 */
function pms_get_restricted_term_message( $term = null ) {

    global $user_ID, $wp_embed, $pms_restriction_check_only;

    if ( ! empty( $pms_restriction_check_only ) )
        return '';

    if ( empty( $term ) ) {
        $term = get_queried_object();
    }

    if ( is_numeric( $term ) ) {
        $term = get_term( (int) $term );
    }

    if ( empty( $term ) || empty( $term->term_id ) ) {
        return '';
    }

    $message_type = ! is_user_logged_in() ? 'logged_out' : 'non_members';
    $settings     = get_option( 'pms_content_restriction_settings' );

    if ( $message_type == 'logged_out' ) {
        $message = isset( $settings['logged_out'] ) ? $settings['logged_out'] : __( 'You do not have access to this content. You need to create an account.', 'paid-member-subscriptions' );
    } else {
        $message = isset( $settings['non_members'] ) ? $settings['non_members'] : __( 'You do not have access to this content. You need the proper subscription.', 'paid-member-subscriptions' );
    }

    $custom_message_enabled = get_term_meta( $term->term_id, 'pms-content-restrict-messages-enabled', true );

    if ( ! empty( $custom_message_enabled ) ) {
        $custom_message = get_term_meta( $term->term_id, 'pms-content-restrict-message-' . $message_type, true );

        if ( ! empty( $custom_message ) ) {
            $message = $custom_message;
        }
    }

    $user_info = get_userdata( $user_ID );

    if ( class_exists( 'PMS_Merge_Tags' ) ) {
        $message = PMS_Merge_Tags::process_merge_tags( $message, $user_info, '' );
    }

    $message = $wp_embed->autoembed( $message );

    add_filter( 'wp_kses_allowed_html', 'pms_wp_kses_allowed_html_iframe', 10, 2 );

    $message = wp_kses_post( $message );

    remove_filter( 'wp_kses_allowed_html', 'pms_wp_kses_allowed_html_iframe', 10, 2 );

    if ( function_exists( 'pms_restriction_message_wpautop' ) ) {
        $message = pms_restriction_message_wpautop( $message );
    }

    return do_shortcode( apply_filters( 'pms_restricted_term_message', $message, $term, $message_type ) );

}


/**
 * Returns the first restricted taxonomy term attached to a post
 *
 * @param int    $post_id
 * @param string $restriction_type Optional. Filter term by effective restriction type.
 *
 * @return WP_Term|false
 *
 */
function pms_get_post_restricted_term( $post_id = 0, $restriction_type = '' ) {

    if ( empty( $post_id ) )
        return false;

    $taxonomies = get_object_taxonomies( get_post_type( $post_id ), 'names' );

    if ( empty( $taxonomies ) )
        return false;

    foreach ( $taxonomies as $taxonomy ) {

        $terms = get_the_terms( $post_id, $taxonomy );

        if ( empty( $terms ) || is_wp_error( $terms ) )
            continue;

        foreach ( $terms as $term ) {

            if ( ! pms_is_term_restricted( $term ) )
                continue;

            if ( ! empty( $restriction_type ) ) {
                $settings            = get_option( 'pms_content_restriction_settings', array() );
                $term_restrict_type  = get_term_meta( $term->term_id, 'pms-content-restrict-type', true );
                $effective_type      = ( $term_restrict_type == 'default' || empty( $term_restrict_type ) ? ( ! empty( $settings['content_restrict_type'] ) ? $settings['content_restrict_type'] : 'message' ) : $term_restrict_type );

                if ( $effective_type !== $restriction_type )
                    continue;
            }

            return $term;

        }
    }

    return false;

}


/**
 * Returns the effective restriction type for a taxonomy term
 *
 * @param WP_Term|int $term
 *
 * @return string
 *
 */
function pms_get_term_restriction_type( $term ) {

    if ( is_numeric( $term ) ) {
        $term = get_term( (int) $term );
    }

    if ( empty( $term ) || empty( $term->term_id ) )
        return '';

    $settings              = get_option( 'pms_content_restriction_settings', array() );
    $term_restriction_type = get_term_meta( $term->term_id, 'pms-content-restrict-type', true );

    if ( $term_restriction_type == 'default' || empty( $term_restriction_type ) ) {
        return ( ! empty( $settings['content_restrict_type'] ) ? $settings['content_restrict_type'] : 'message' );
    }

    return $term_restriction_type;

}


/**
 * Returns the effective restriction type source for a single post when taxonomy restrictions are also present
 *
 * @param int            $post_id
 * @param WP_Term|false  $restricted_term
 *
 * @return string post|taxonomy
 *
 */
function pms_get_post_taxonomy_restriction_type_source( $post_id, $restricted_term = false ) {

    $user_status           = get_post_meta( $post_id, 'pms-content-restrict-user-status', true );
    $post_restriction_type = get_post_meta( $post_id, 'pms-content-restrict-type', true );

    if ( ! empty( $user_status ) && $user_status == 'loggedin' )
        return 'post';

    if ( pms_post_has_direct_subscription_restrictions( $post_id ) && ! empty( $post_restriction_type ) && $post_restriction_type !== 'default' )
        return 'post';

    if ( ! empty( $restricted_term ) )
        return 'taxonomy';

    return 'post';

}


/**
 * Returns the effective restriction type for a single post when taxonomy restrictions are also present
 *
 * @param int            $post_id
 * @param WP_Term|false  $restricted_term
 *
 * @return string
 *
 */
function pms_get_post_taxonomy_restriction_type( $post_id, $restricted_term = false ) {

    $settings              = get_option( 'pms_content_restriction_settings', array() );
    $post_restriction_type = get_post_meta( $post_id, 'pms-content-restrict-type', true );
    $type_source           = pms_get_post_taxonomy_restriction_type_source( $post_id, $restricted_term );

    if ( $type_source === 'taxonomy' && ! empty( $restricted_term ) )
        return pms_get_term_restriction_type( $restricted_term );

    if ( $post_restriction_type == 'default' || empty( $post_restriction_type ) )
        return ( ! empty( $settings['content_restrict_type'] ) ? $settings['content_restrict_type'] : 'message' );

    return $post_restriction_type;

}


/**
 * Handle single posts restricted through attached taxonomy terms, even when themes/builders bypass the_content
 *
 */
function pms_handle_single_post_taxonomy_restriction() {

    if ( ! is_singular() )
        return;

    global $post;

    if ( empty( $post ) || empty( $post->ID ) )
        return;

    $restricted_term = pms_get_post_restricted_term( $post->ID );

    if ( empty( $restricted_term ) )
        return;

    $effective_restriction_type = pms_get_post_taxonomy_restriction_type( $post->ID, $restricted_term );
    $restriction_type_source    = pms_get_post_taxonomy_restriction_type_source( $post->ID, $restricted_term );

    if ( $restriction_type_source !== 'taxonomy' || $effective_restriction_type !== 'message' )
        return;

    if ( ! pms_is_post_restricted( $post->ID ) )
        return;

    $restricted_message = pms_get_restricted_term_message( $restricted_term );
    $GLOBALS['pms_taxonomy_restriction_message_injected'] = true;

    $post->post_content = $restricted_message;
    $post->post_excerpt = '';

    global $wp_query;

    if ( ! empty( $wp_query->posts ) && isset( $wp_query->posts[0] ) ) {
        $wp_query->posts[0]->post_content = $restricted_message;
        $wp_query->posts[0]->post_excerpt = '';
    }

}
add_action( 'template_redirect', 'pms_handle_single_post_taxonomy_restriction', 9 );

/**
 * Checks to see if the current single post is restricted through an attached taxonomy term and redirects the user
 *
 */
function pms_restricted_single_post_taxonomy_redirect() {

    if( ! is_singular() )
        return;

    global $post;

    if( empty( $post ) || empty( $post->ID ) )
        return;

    $restricted_term = pms_get_post_restricted_term( $post->ID );

    if ( empty( $restricted_term ) )
        return;

    if ( pms_get_post_taxonomy_restriction_type_source( $post->ID, $restricted_term ) !== 'taxonomy' )
        return;

    if ( pms_get_post_taxonomy_restriction_type( $post->ID, $restricted_term ) !== 'redirect' )
        return;

    if( ! pms_is_post_restricted( $post->ID ) )
        return;

    $redirect_url               = '';
    $settings                   = get_option( 'pms_content_restriction_settings', array() );
    $term_subscription_plans    = get_term_meta( $restricted_term->term_id, 'pms-content-restrict-subscription-plan' );
    $term_redirect_url_enabled  = get_term_meta( $restricted_term->term_id, 'pms-content-restrict-custom-redirect-url-enabled', true );
    $term_redirect_url          = get_term_meta( $restricted_term->term_id, 'pms-content-restrict-custom-redirect-url', true );
    $term_non_member_redirect   = get_term_meta( $restricted_term->term_id, 'pms-content-restrict-custom-non-member-redirect-url', true );
    $non_member_redirect_url    = '';

    $redirect_url = ( ! empty( $term_redirect_url_enabled ) && ! empty( $term_redirect_url ) ? $term_redirect_url : '' );
    $non_member_redirect_url = ( ! empty( $term_redirect_url_enabled ) && ! empty( $term_non_member_redirect ) ? $term_non_member_redirect : '' );

    if ( ! empty( $non_member_redirect_url ) && is_user_logged_in() && ! pms_is_member( get_current_user_id(), $term_subscription_plans ) ) {
        $redirect_url = $non_member_redirect_url;
    }

    if( empty( $redirect_url ) ) {
        $redirect_url = ( ! empty( $settings['content_restrict_redirect_url'] ) ? $settings['content_restrict_redirect_url'] : '' );
        $non_member_redirect_url = ( ! empty( $settings['content_restrict_non_member_redirect_url'] ) ? $settings['content_restrict_non_member_redirect_url'] : '' );

        if ( ! empty( $non_member_redirect_url ) && is_user_logged_in() && ! pms_is_member( get_current_user_id(), $term_subscription_plans ) ) {
            $redirect_url = $non_member_redirect_url;
        }
    }

    if( empty( $redirect_url ) )
        return;

    $current_url = pms_get_current_page_url();

    if( $current_url == $redirect_url )
        return;

    $add_redirect_to = apply_filters( 'pms_content_restriction_redirect_add_redirect_to_parameter', true, $current_url );

    $query_args = array();

    if ( $add_redirect_to ) {
        $query_args['redirect_to'] = $current_url;
    }

    $redirect_url = add_query_arg( $query_args, pms_add_missing_http( $redirect_url ) );

    nocache_headers();
    wp_redirect( apply_filters( 'pms_restricted_single_post_taxonomy_redirect_url', $redirect_url, $restricted_term, $post ) );
    exit;

}
add_action( 'template_redirect', 'pms_restricted_single_post_taxonomy_redirect', 8 );


/**
 * Checks to see if the current post is restricted and if any redirect URLs are in place
 * the user is redirected to the URL with the highest priority
 *
 */
function pms_restricted_post_redirect() {

    if( ! is_singular() )
        return;

    global $post;

    if( empty( $post ) || empty( $post->ID ) )
        return;

    /**
     * Filter to change the $post_id of the current restricted post
     *
     * This is useful when wanting the redirect of the current post to actually
     * be from another post
     *
     */
    $post_id = apply_filters( 'pms_restricted_post_redirect_post_id', $post->ID );

    $redirect_url             = '';
    $post_restriction_type    = get_post_meta( $post_id, 'pms-content-restrict-type', true );
    $settings                 = get_option( 'pms_content_restriction_settings', array() );
    $general_restriction_type = ( ! empty( $settings['content_restrict_type'] ) ? $settings['content_restrict_type'] : 'message' );
    $post_subscription_plans  = get_post_meta( $post_id, 'pms-content-restrict-subscription-plan' );
    $non_member_redirect_url  = '';

    if( ! in_array( $post_restriction_type, array( '', 'default', 'redirect' ) ) )
        return;

    if( $post_restriction_type !== 'redirect' && $general_restriction_type !== 'redirect' )
        return;

    if( ! pms_is_post_restricted( $post_id ) )
        return;

    /**
     * Get the redirect URL from the post meta if enabled
     *
     */
    if( $post_restriction_type === 'redirect' ) {

        $post_redirect_url_enabled      = get_post_meta( $post_id, 'pms-content-restrict-custom-redirect-url-enabled', true );
        $post_redirect_url              = get_post_meta( $post_id, 'pms-content-restrict-custom-redirect-url', true );
        $post_non_member_redirect_url   = get_post_meta( $post_id, 'pms-content-restrict-custom-non-member-redirect-url', true );

        $redirect_url = ( ! empty( $post_redirect_url_enabled ) && ! empty( $post_redirect_url ) ? $post_redirect_url : '' );
        $non_member_redirect_url = ( ! empty( $post_redirect_url_enabled ) && ! empty( $post_non_member_redirect_url ) ? $post_non_member_redirect_url : '' );

    }
    if ( !empty( $non_member_redirect_url) ){
        if ( is_user_logged_in() && isset( $post_subscription_plans ) && !pms_is_member( get_current_user_id(), $post_subscription_plans ) ){
            $redirect_url = $non_member_redirect_url;
        }
    }

    /**
     * If the post doesn't have a custom redirect URL set, get the default from the Settings page
     *
     */
    if( empty( $redirect_url ) ) {

        $redirect_url = ( ! empty( $settings['content_restrict_redirect_url'] ) ? $settings['content_restrict_redirect_url'] : '' );
        $non_member_redirect_url = ( ! empty( $settings['content_restrict_non_member_redirect_url'] ) ? $settings['content_restrict_non_member_redirect_url'] : '' );
        if ( !empty( $non_member_redirect_url ) ){
            if ( is_user_logged_in() && isset( $post_subscription_plans ) && !pms_is_member( get_current_user_id(), $post_subscription_plans ) ){
                $redirect_url = $non_member_redirect_url;
            }
        }
    }

    if( empty( $redirect_url ) )
        return;

    /**
     * To avoid a redirect loop we break in case the redirect URL is the same as
     * the current page URl
     *
     */
    $current_url = pms_get_current_page_url();

    if( $current_url == $redirect_url )
        return;

    $add_redirect_to = apply_filters( 'pms_content_restriction_redirect_add_redirect_to_parameter', true, $current_url );

    $query_args = array();

    if ( $add_redirect_to ) {
        $query_args['redirect_to'] = $current_url;
    }

    // Pass the correct referer URL forward
    $redirect_url = add_query_arg( $query_args, pms_add_missing_http( $redirect_url ) );

    /**
     * Redirect
     *
     */
    nocache_headers();
    wp_redirect( apply_filters( 'pms_restricted_post_redirect_url', $redirect_url ) );
    exit;

}
add_action( 'template_redirect', 'pms_restricted_post_redirect' );

/**
 * Checks to see if the current taxonomy archive is restricted and if any redirect URLs are in place
 * the user is redirected to the URL with the highest priority
 *
 */
function pms_restricted_term_redirect() {

    if ( ! is_category() && ! is_tag() && ! is_tax() )
        return;

    $term = get_queried_object();

    if ( empty( $term ) || empty( $term->term_id ) )
        return;

    $redirect_url             = '';
    $term_restriction_type    = get_term_meta( $term->term_id, 'pms-content-restrict-type', true );
    $settings                 = get_option( 'pms_content_restriction_settings', array() );
    $general_restriction_type = ( ! empty( $settings['content_restrict_type'] ) ? $settings['content_restrict_type'] : 'message' );
    $term_subscription_plans  = get_term_meta( $term->term_id, 'pms-content-restrict-subscription-plan' );
    $non_member_redirect_url  = '';

    if ( $term_restriction_type !== 'redirect' && $general_restriction_type !== 'redirect' )
        return;

    if ( ! in_array( $term_restriction_type, array( '', 'default', 'redirect' ) ) )
        return;

    if ( ! pms_is_term_restricted( $term ) )
        return;

    if ( $term_restriction_type === 'redirect' ) {

        $term_redirect_url_enabled    = get_term_meta( $term->term_id, 'pms-content-restrict-custom-redirect-url-enabled', true );
        $term_redirect_url            = get_term_meta( $term->term_id, 'pms-content-restrict-custom-redirect-url', true );
        $term_non_member_redirect_url = get_term_meta( $term->term_id, 'pms-content-restrict-custom-non-member-redirect-url', true );

        $redirect_url = ( ! empty( $term_redirect_url_enabled ) && ! empty( $term_redirect_url ) ? $term_redirect_url : '' );
        $non_member_redirect_url = ( ! empty( $term_redirect_url_enabled ) && ! empty( $term_non_member_redirect_url ) ? $term_non_member_redirect_url : '' );

    }

    if ( ! empty( $non_member_redirect_url ) ) {
        if ( is_user_logged_in() && isset( $term_subscription_plans ) && ! pms_is_member( get_current_user_id(), $term_subscription_plans ) ) {
            $redirect_url = $non_member_redirect_url;
        }
    }

    if ( empty( $redirect_url ) ) {

        $redirect_url = ( ! empty( $settings['content_restrict_redirect_url'] ) ? $settings['content_restrict_redirect_url'] : '' );
        $non_member_redirect_url = ( ! empty( $settings['content_restrict_non_member_redirect_url'] ) ? $settings['content_restrict_non_member_redirect_url'] : '' );

        if ( ! empty( $non_member_redirect_url ) ) {
            if ( is_user_logged_in() && isset( $term_subscription_plans ) && ! pms_is_member( get_current_user_id(), $term_subscription_plans ) ) {
                $redirect_url = $non_member_redirect_url;
            }
        }

    }

    if ( empty( $redirect_url ) )
        return;

    $current_url = pms_get_current_page_url();

    if ( $current_url == $redirect_url )
        return;

    $add_redirect_to = apply_filters( 'pms_content_restriction_redirect_add_redirect_to_parameter', true, $current_url );

    $query_args = array();

    if ( $add_redirect_to ) {
        $query_args['redirect_to'] = $current_url;
    }

    $redirect_url = add_query_arg( $query_args, pms_add_missing_http( $redirect_url ) );

    nocache_headers();
    wp_redirect( apply_filters( 'pms_restricted_term_redirect_url', $redirect_url, $term ) );
    exit;

}
add_action( 'template_redirect', 'pms_restricted_term_redirect', 1 );

/**
 * Handle the Template restrict type case
 *
 */
function pms_restrict_page_template( $template ) {

    //don't do anything for archives
    if( !is_singular() )
        return $template;

    global $post;
    $post_restriction_type    = get_post_meta( $post->ID, 'pms-content-restrict-type', true );
    $settings                 = get_option( 'pms_content_restriction_settings', array() );

    if( $post_restriction_type == 'default' || empty( $post_restriction_type ) )
        $post_restriction_type = ( ! empty( $settings['content_restrict_type'] ) ? $settings['content_restrict_type'] : 'message' );

    //only continue if we have a template restriction type
    if( $post_restriction_type == 'template' ) {
        $restrict_template =  ( ! empty( $settings['content_restrict_template'] ) ? $settings['content_restrict_template'] : '' );

        if( !empty( $restrict_template ) ) {
            if ( pms_is_post_restricted( $post->ID ) ) {

                if ( did_action( 'elementor/loaded' ) ) {
                    if( strpos( $restrict_template, 'elementor_template_' ) !== false ) {
                        $elementor_template = pms_elementor_render_template( str_replace( 'elementor_template_', '', $restrict_template ) );

                        if ( ! empty( $elementor_template ) )
                            return $elementor_template;

                        return $template;
                    }
                }

                $new_template = locate_template( array( $restrict_template ) );

                if ( !empty( $new_template ) )
                    return $new_template;

            }
        }
    }

    return $template;
}
add_filter( 'template_include', 'pms_restrict_page_template', 999 );

function pms_restrict_single_post_taxonomy_template( $template ) {

    if( !is_singular() )
        return $template;

    global $post;

    if ( empty( $post ) || empty( $post->ID ) )
        return $template;

    $restricted_term = pms_get_post_restricted_term( $post->ID );

    if ( empty( $restricted_term ) )
        return $template;

    if ( pms_get_post_taxonomy_restriction_type_source( $post->ID, $restricted_term ) !== 'taxonomy' )
        return $template;

    if ( pms_get_post_taxonomy_restriction_type( $post->ID, $restricted_term ) !== 'template' )
        return $template;

    $settings = get_option( 'pms_content_restriction_settings', array() );
    $restrict_template = ( ! empty( $settings['content_restrict_template'] ) ? $settings['content_restrict_template'] : '' );

    if ( empty( $restrict_template ) || ! pms_is_post_restricted( $post->ID ) )
        return $template;

    if ( did_action( 'elementor/loaded' ) ) {
        if( strpos( $restrict_template, 'elementor_template_' ) !== false ) {
            $elementor_template = pms_elementor_render_template( str_replace( 'elementor_template_', '', $restrict_template ) );

            if ( ! empty( $elementor_template ) )
                return $elementor_template;

            return $template;
        }
    }

    $new_template = locate_template( array( $restrict_template ) );

    if ( ! empty( $new_template ) )
        return $new_template;

    return $template;
}
add_filter( 'template_include', 'pms_restrict_single_post_taxonomy_template', 998 );

function pms_restrict_taxonomy_template( $template ) {

    if ( ! is_category() && ! is_tag() && ! is_tax() )
        return $template;

    $term = get_queried_object();

    if ( empty( $term ) || empty( $term->term_id ) )
        return $template;

    if ( ! pms_is_term_restricted( $term ) )
        return $template;

    $term_restriction_type = get_term_meta( $term->term_id, 'pms-content-restrict-type', true );
    $settings              = get_option( 'pms_content_restriction_settings', array() );

    if ( $term_restriction_type == 'default' || empty( $term_restriction_type ) )
        $term_restriction_type = ( ! empty( $settings['content_restrict_type'] ) ? $settings['content_restrict_type'] : 'message' );

    // message type: take over the archive and print the message (works on classic and block themes)
    if ( $term_restriction_type == 'message' )
        return pms_render_restricted_message_template( pms_get_restricted_term_message( $term ), 'pms//restricted-term-' . $term->term_id );

    if ( $term_restriction_type == 'template' ) {
        $restrict_template = ( ! empty( $settings['content_restrict_template'] ) ? $settings['content_restrict_template'] : '' );

        if ( ! empty( $restrict_template ) ) {

            if ( did_action( 'elementor/loaded' ) ) {
                if ( strpos( $restrict_template, 'elementor_template_' ) !== false ) {
                    $elementor_template = pms_elementor_render_template( str_replace( 'elementor_template_', '', $restrict_template ) );

                    if ( ! empty( $elementor_template ) )
                        return $elementor_template;

                    return $template;
                }
            }

            $new_template = locate_template( array( $restrict_template ) );

            if ( ! empty( $new_template ) )
                return $new_template;

        }
    }

    return $template;
}
add_filter( 'template_include', 'pms_restrict_taxonomy_template', 999 );

function pms_elementor_render_template( $template_id ) {
    if ( did_action( 'elementor/loaded' ) ) {

        $content = \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $template_id, true );  

        if ( !empty( $content ) ) {
            get_header();
            echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            get_footer();
            exit; // Prevent WordPress from loading the default template
        }

    }

    return '';
}

/**
 * Render a restriction message as a standalone archive page, for both classic and block themes
 *
 * - on block themes it returns the block template canvas with the message wrapped in the theme header and footer, so it inherits the theme chrome and styles
 * - on classic themes it prints the message between get_header() and get_footer(), then exits
 * - meant to be returned from a template_include filter, e.g. return pms_render_restricted_message_template( $message, $id )
 *
 * @param string $message
 * @param string $template_id
 * @return string
 */
function pms_render_restricted_message_template( $message, $template_id = 'pms//restricted-archive' ) {

    if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {

        // build the page as blocks: theme header, the message in a centered main area, theme footer
        global $_wp_current_template_content, $_wp_current_template_id;

        $_wp_current_template_id      = $template_id;
        $_wp_current_template_content =
            '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' .
            '<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group">' .
            '<!-- wp:html -->' . $message . '<!-- /wp:html -->' .
            '</main><!-- /wp:group -->' .
            '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';

        return ABSPATH . WPINC . '/template-canvas.php';
    }

    get_header();
    ?>
    <div class="pms-restricted-archive" style="max-width:1200px; margin:0 auto; padding:40px 20px;">
        <?php echo $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <?php
    get_footer();
    exit;
}


/* if the Static Posts Page has a restriction on it hijack the query */
add_action( 'template_redirect', 'pms_content_restriction_posts_page_handle_query', 1 );
function pms_content_restriction_posts_page_handle_query(){
    if( is_home() ){
        $posts_page_id = get_option( 'page_for_posts' );
        if( $posts_page_id ) {
            if (pms_is_post_restricted($posts_page_id)) {
                pms_content_restriction_force_page($posts_page_id);
            }
        }
    }
}


/* if the Static Posts Page has a restriction on it hijack the template back to the Page Template */
add_filter( 'template_include', 'pms_content_restriction_posts_page_template', 100 );
function pms_content_restriction_posts_page_template( $template ){
    if( is_home() ){
        $posts_page_id = get_option( 'page_for_posts' );
        if( $posts_page_id ) {
            if (pms_is_post_restricted($posts_page_id)) {
                $template = get_page_template();
            }
        }
    }
    return $template;
}

/* Change the query to a single post */
function pms_content_restriction_force_page( $posts_page_id ){
    if( $posts_page_id ) {
        global $wp_query, $post;
        $post = get_post($posts_page_id);
        $wp_query->posts = array($post);
        $wp_query->post_count = 1;
        $wp_query->is_singular = true;
        $wp_query->is_singule = true;
        $wp_query->is_archive = false;
    }
}

if( function_exists( 'bp_is_current_component' ) )
    add_filter( 'pms_restricted_post_redirect_post_id', 'pms_restrict_buddypress_pages' );

function pms_restrict_buddypress_pages( $post_id ){

    if( bp_is_current_component('activity') ){

        $bp_pages = get_option('bp-pages');
        $post_id  = $bp_pages['activity'];

    }

    if( bp_is_current_component('members') ){

        $bp_pages = get_option('bp-pages');
        $post_id  = $bp_pages['members'];

    }

    return $post_id;

}


/**
 * Exclude Restricted Posts From Query
 */

$settings = get_option( 'pms_content_restriction_settings' );

if( !isset( $settings['pms_includeRestrictedPosts'] ) || $settings['pms_includeRestrictedPosts'] != 'yes' ){

    /**
     * Post IDs that have a restriction rule on the post or on one of its terms.
     *
     * One list for the whole site, stored in one entry that every build replaces. It is built again when the
     * stored one belongs to another version or is older than 2 hours.
     * Posts of every status are listed, so a post that is published later is already in it.
     *
     * @return int[]
     */
    function pms_get_restrictable_post_ids() {

        $version = pms_restricted_post_query_cache_version();
        $stored  = get_transient( 'pms_cr_candidates' );

        if ( is_array( $stored ) && isset( $stored['version'], $stored['built'], $stored['ids'] ) && is_array( $stored['ids'] ) && $stored['version'] === $version && time() - (int) $stored['built'] < 2 * HOUR_IN_SECONDS )
            return $stored['ids'];

        global $wpdb;

        $meta_keys = array(
            'pms-content-restrict-user-status',
            'pms-content-restrict-subscription-plan',
            'pms-content-restrict-all-subscription-plans',
        );

        $meta_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
            WHERE meta_key IN ( %s, %s, %s ) AND meta_value != ''",
            $meta_keys
        ) );

        $term_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT tr.object_id FROM {$wpdb->termmeta} tm
            INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
            INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
            WHERE tm.meta_key IN ( %s, %s, %s ) AND tm.meta_value != ''",
            $meta_keys
        ) );

        $post_ids = array_values( array_unique( array_map( 'intval', array_merge( (array) $meta_ids, (array) $term_ids ) ) ) );

        /**
         * Post IDs restricted by something other than the core meta keys.
         *
         * Code that restricts posts through pms_post_restricted_check adds its posts here to keep listing pages full.
         * A post that is missing is still removed from the results, see pms_remove_restricted_posts_from_results().
         *
         * @param int[] $post_ids Posts that already carry a core restriction.
         */
        $post_ids = apply_filters( 'pms_restricted_post_query_candidate_ids', $post_ids );
        $post_ids = array_values( array_unique( array_map( 'intval', (array) $post_ids ) ) );

        global $pms_stored_restrictable_posts;

        // Kept for a day, longer than any list built from it, for pms_is_stored_restrictable_post().
        set_transient( 'pms_cr_candidates', array( 'version' => $version, 'built' => time(), 'ids' => $post_ids ), DAY_IN_SECONDS );

        $pms_stored_restrictable_posts = null;

        return $post_ids;
    }

    /**
     * Whether the post is on the stored candidate list, whatever version that list belongs to.
     *
     * Never builds the list. It runs on every term change of every post, where a build per call would scan the
     * meta tables again and again during an import.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    function pms_is_stored_restrictable_post( $post_id ) {

        // The stored IDs as array keys, for this request. pms_get_restrictable_post_ids() empties it when it stores a new list.
        global $pms_stored_restrictable_posts;

        if ( ! is_array( $pms_stored_restrictable_posts ) ) {
            $stored = get_transient( 'pms_cr_candidates' );

            $pms_stored_restrictable_posts = is_array( $stored ) && isset( $stored['ids'] ) && is_array( $stored['ids'] ) ? array_flip( array_map( 'intval', $stored['ids'] ) ) : array();
        }

        return isset( $pms_stored_restrictable_posts[ (int) $post_id ] );
    }

    /**
     * Adds the post IDs reached by a Global Content Restriction rule.
     *
     * This lives in core because the add-on updates on its own, and a site can run an add-on version that knows
     * nothing about the list. A rule with no taxonomy reaches every post of that type.
     *
     * @param int[] $post_ids Posts already selected for query exclusion.
     * @return int[]
     */
    function pms_gcr_restricted_query_candidate_ids( $post_ids ) {

        if ( ! class_exists( 'PMS_IN_Meta_Box_Subscription_Content_Restriction' ) )
            return $post_ids;

        foreach ( pms_get_subscription_plans() as $plan ) {
            $nr_of_rules = (int) get_post_meta( $plan->id, 'pms_nr_of_rules', true );

            for ( $rule = 1; $rule <= $nr_of_rules; $rule++ ) {
                $post_type = get_post_meta( $plan->id, 'pms_content_rule_post_type_' . $rule, true );

                if ( empty( $post_type ) )
                    continue;

                $taxonomies = get_post_meta( $plan->id, 'pms_content_rule_taxonomies_' . $rule, true );

                if ( empty( $taxonomies ) ) {
                    $post_ids = array_merge( $post_ids, get_posts( array(
                        'post_type'        => $post_type,
                        'post_status'      => 'any',
                        'posts_per_page'   => -1,
                        'nopaging'         => true,
                        'fields'           => 'ids',
                        'suppress_filters' => true,
                    ) ) );
                    continue;
                }

                foreach ( explode( ',', $taxonomies ) as $taxonomy ) {
                    $terms = get_post_meta( $plan->id, 'pms_content_rule_tax_terms_' . $post_type . '_' . $taxonomy, true );

                    if ( empty( $terms ) )
                        $term_ids = get_terms( array( 'taxonomy' => $taxonomy, 'fields' => 'ids', 'hide_empty' => false ) );
                    else
                        $term_ids = wp_parse_id_list( explode( ',', $terms ) );

                    if ( empty( $term_ids ) || is_wp_error( $term_ids ) )
                        continue;

                    $object_ids = get_objects_in_term( $term_ids, $taxonomy );

                    if ( ! is_wp_error( $object_ids ) )
                        $post_ids = array_merge( $post_ids, array_map( 'intval', $object_ids ) );
                }
            }
        }

        return $post_ids;
    }
    add_filter( 'pms_restricted_post_query_candidate_ids', 'pms_gcr_restricted_query_candidate_ids' );

    /**
     * Adds the post IDs named by a Content Dripping rule.
     *
     * In core for the same reason as pms_gcr_restricted_query_candidate_ids().
     *
     * @param int[] $post_ids Posts already selected for query exclusion.
     * @return int[]
     */
    function pms_cd_restricted_query_candidate_ids( $post_ids ) {

        if ( ! function_exists( 'pms_in_cd_filter_content' ) )
            return $post_ids;

        $sets = get_posts( array(
            'post_type'        => 'pms-content-dripping',
            'post_status'      => 'active',
            'posts_per_page'   => -1,
            'nopaging'         => true,
            'fields'           => 'ids',
            'suppress_filters' => true,
        ) );

        foreach ( $sets as $set_id ) {
            $rules = get_post_meta( $set_id, 'pms-content-dripping-rules', true );

            if ( empty( $rules ) || ! is_array( $rules ) )
                continue;

            foreach ( $rules as $rule ) {
                if ( empty( $rule['type'] ) || empty( $rule['content'] ) )
                    continue;

                if ( $rule['type'] === 'pms_list_of_posts' ) {
                    $post_ids = array_merge( $post_ids, wp_parse_id_list( $rule['content'] ) );
                    continue;
                }

                $object_ids = get_objects_in_term( wp_parse_id_list( $rule['content'] ), $rule['type'] );

                if ( ! is_wp_error( $object_ids ) )
                    $post_ids = array_merge( $post_ids, array_map( 'intval', $object_ids ) );
            }
        }

        return $post_ids;
    }
    add_filter( 'pms_restricted_post_query_candidate_ids', 'pms_cd_restricted_query_candidate_ids' );

    /**
     * The Content Dripping rules a user has unlocked.
     *
     * Reads the same subscription row and applies the same tests as pms_in_cd_is_rule_content_available(),
     * so two users with the same result get the same answer for every dripped post.
     *
     * @param int $user_id User ID.
     * @return string Set and rule numbers, empty when nothing is unlocked.
     */
    function pms_cd_unlocked_rules_signature( $user_id ) {

        $unlocked = array();
        $member   = pms_get_member( $user_id );

        $sets = get_posts( array(
            'post_type'        => 'pms-content-dripping',
            'post_status'      => 'active',
            'posts_per_page'   => -1,
            'nopaging'         => true,
            'fields'           => 'ids',
            'suppress_filters' => true,
        ) );

        foreach ( $sets as $set_id ) {
            $subscription = $member->get_subscription( get_post_meta( $set_id, 'pms_content_dripping_set_subscription_plan', true ) );

            if ( empty( $subscription ) || ! in_array( $subscription['status'], array( 'active', 'canceled' ) ) )
                continue;

            $rules = get_post_meta( $set_id, 'pms-content-dripping-rules', true );

            if ( empty( $rules ) || ! is_array( $rules ) )
                continue;

            foreach ( $rules as $index => $rule ) {
                $delay = ( isset( $rule['delay'] ) ? $rule['delay'] : '' ) . ' ' . ( isset( $rule['delay_unit'] ) ? $rule['delay_unit'] : '' );

                if ( ! ( strtotime( $subscription['start_date'] . '+' . $delay ) > time() ) )
                    $unlocked[] = $set_id . '.' . $index;
            }
        }

        return implode( ',', $unlocked );
    }

    /**
     * Visitor type for the restricted-ID cache.
     *
     * Logged-out visitors share one entry. Logged-in visitors share an entry per plan set.
     * A subscription past its expiration date gets its own entry: core stops counting it,
     * while Global Content Restriction and Content Dripping go by its status alone.
     * Content Dripping also splits that set by the rules the user has unlocked, so members share an entry
     * whatever their start date, and a member moves to the next entry the moment a rule unlocks.
     * The filter pms_restricted_visitor_cache_key splits it further.
     *
     * @return string
     */
    function pms_restricted_visitor_cache_key() {

        $user_id = get_current_user_id();
        $key     = 'out';

        if ( is_user_logged_in() ) {
            $plans = array();

            foreach ( pms_get_member_subscriptions( array( 'user_id' => $user_id ) ) as $subscription ) {
                if ( $subscription->status !== 'active' && $subscription->status !== 'canceled' )
                    continue;

                $plan = (int) $subscription->subscription_plan_id;

                if ( ! empty( $subscription->expiration_date ) && time() > strtotime( $subscription->expiration_date ) )
                    $plan .= ':lapsed';

                $plans[] = $plan;
            }

            $dripping = function_exists( 'pms_in_cd_filter_content' ) ? pms_cd_unlocked_rules_signature( $user_id ) : '';

            sort( $plans );

            $key = empty( $plans ) && '' === $dripping ? 'in' : 'plans-' . md5( implode( ',', $plans ) . ( '' !== $dripping ? '|' . $dripping : '' ) );
        }

        /**
         * Filters the visitor type that the current visitor shares a restricted-post list with.
         *
         * Code that changes what a visitor may see through pms_is_member or pms_post_restricted_check, by
         * anything other than the visitor's own subscriptions, has to give those visitors a key of their own.
         * The key may only depend on the user: the list is rebuilt in the background as a user with that key.
         *
         * @param string $key     Visitor type.
         * @param int    $user_id User ID, 0 for a logged-out visitor.
         */
        $filtered = apply_filters( 'pms_restricted_visitor_cache_key', $key, $user_id );

        if ( $filtered === $key || ! is_scalar( $filtered ) )
            return $key;

        // The key is part of a transient name.
        return preg_match( '/^[a-z0-9\-]{1,40}$/', (string) $filtered ) ? (string) $filtered : 'custom-' . md5( (string) $filtered );
    }

    /**
     * Whether the current user sees all content.
     *
     * @return bool
     */
    function pms_current_user_bypasses_content_restriction() {

        return current_user_can( 'manage_options' ) || current_user_can( apply_filters( 'pms_content_restriction_capability', 'pms_bypass_content_restriction' ) );
    }

    /**
     * How long an out of date list stays in use while its rebuild is pending.
     *
     * @return int Seconds.
     */
    function pms_restricted_post_list_grace_period() {

        return 10 * MINUTE_IN_SECONDS;
    }

    /**
     * Post IDs the current visitor cannot see, from the list stored for this visitor type.
     *
     * A missing or out of date list is queued for the background rebuild and, unless the caller asks for it,
     * not built here. An out of date list keeps the pages full while that rebuild runs, but only for the grace period: it can
     * still name a post whose restriction was removed, and nothing else would show that post again. After that,
     * and when no list is stored, pms_remove_restricted_posts_from_results() alone hides the restricted posts.
     *
     * A caller that needs a current list gets one build attempt of about 2 seconds per request, which saves its
     * progress for the next request and the background rebuild. Until the list is current, that caller gets every
     * restrictable post the build has not found visible yet, so a member can miss a post they may read for a while.
     *
     * @param bool $build_if_out_of_date Build the list in this request when the stored one is missing or out of date.
     *                                   For queries pms_remove_restricted_posts_from_results() cannot check.
     * @return int[]
     */
    function pms_query_restricted_post_ids( $build_if_out_of_date = false ) {

        // Kept per request. pms_reset_restriction_result_caches() empties it.
        global $pms_restricted_post_lists;

        $user_id = get_current_user_id();
        $key     = $user_id . '|' . pms_restricted_post_query_cache_version();

        if ( ! isset( $pms_restricted_post_lists[ $key ] ) )
            $pms_restricted_post_lists[ $key ] = pms_load_restricted_post_list();

        $list = $pms_restricted_post_lists[ $key ];

        if ( ! $build_if_out_of_date || $list['current'] )
            return $list['ids'];

        if ( ! isset( $list['fail_closed'] ) ) {
            $visitor_key = pms_restricted_visitor_cache_key();
            $lock        = 'pms_cr_lock_' . $visitor_key;

            // Not atomic: two requests that check it at the same moment both build.
            if ( false === get_transient( $lock ) ) {
                set_transient( $lock, 1, 30 );
                pms_build_restricted_post_list( $visitor_key, $user_id, time() + 2 );
                delete_transient( $lock );
                $list = pms_load_restricted_post_list();
            }

            if ( ! $list['current'] ) {
                $progress = get_transient( 'pms_cr_progress_' . $visitor_key );
                $resumes  = is_array( $progress ) && isset( $progress['version'], $progress['todo'], $progress['ids'] ) && $progress['version'] === pms_restricted_post_query_cache_version();

                $list['fail_closed'] = array_map( 'intval', $resumes ? array_merge( (array) $progress['ids'], (array) $progress['todo'] ) : pms_get_restrictable_post_ids() );
            }

            // Stored after the build, which empties the lists kept for this request.
            $pms_restricted_post_lists[ $key ] = $list;
        }

        return $list['current'] ? $list['ids'] : $list['fail_closed'];
    }

    /**
     * Reads the stored list of the current visitor type and queues its rebuild when it is missing or out of date.
     *
     * @return array {
     *     @type int[] $ids     The stored IDs, empty when the list is missing or out of date for too long.
     *     @type bool  $current Whether the list was built for the current version in the last 2 hours.
     * }
     */
    function pms_load_restricted_post_list() {

        if ( pms_current_user_bypasses_content_restriction() )
            return array( 'ids' => array(), 'current' => true );

        $visitor_key = pms_restricted_visitor_cache_key();
        $list        = get_transient( 'pms_cr_list_' . $visitor_key );

        if ( ! is_array( $list ) || ! isset( $list['ids'], $list['version'], $list['built'] ) || ! is_scalar( $list['version'] ) )
            $list = array( 'version' => '', 'built' => 0, 'ids' => array() );

        $list['version'] = (string) $list['version'];
        $same_version    = $list['version'] === pms_restricted_post_query_cache_version();
        $age          = time() - (int) $list['built'];
        $grace        = pms_restricted_post_list_grace_period();
        $current      = $same_version && $age <= 2 * HOUR_IN_SECONDS;

        if ( ! $current )
            pms_queue_restricted_post_list_rebuild( $visitor_key, get_current_user_id() );

        if ( ( $same_version || time() - pms_restricted_post_list_out_of_date_since( $list['version'] ) < $grace ) && $age < 2 * HOUR_IN_SECONDS + $grace )
            return array( 'ids' => array_map( 'intval', (array) $list['ids'] ), 'current' => $current );

        return array( 'ids' => array(), 'current' => $current );
    }

    /**
     * Queues the list of a visitor type for the background rebuild.
     *
     * The queue maps each visitor type to one user of that type. The rebuild checks the posts as that user.
     * It holds 100 visitor types at most. A type that does not fit is queued by a later request.
     *
     * @param string $visitor_key Visitor type, from pms_restricted_visitor_cache_key().
     * @param int    $user_id     A user of that type, 0 for logged-out visitors.
     */
    function pms_queue_restricted_post_list_rebuild( $visitor_key, $user_id ) {

        if ( ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) )
            return;

        $queue = get_option( 'pms_restricted_post_query_rebuild_queue', array() );

        if ( ! is_array( $queue ) )
            $queue = array();

        if ( ! isset( $queue[ $visitor_key ] ) && count( $queue ) < 100 ) {
            $queue[ $visitor_key ] = (int) $user_id;
            update_option( 'pms_restricted_post_query_rebuild_queue', $queue, false );
        }

        // One rebuild is pending or running at a time, whatever the number of visitors that ask for it.
        if ( ! as_has_scheduled_action( 'pms_rebuild_restricted_post_lists', null, 'pms_content_restriction' ) )
            as_enqueue_async_action( 'pms_rebuild_restricted_post_lists', array(), 'pms_content_restriction', true );
    }

    /**
     * Background rebuild of the queued lists, an Action Scheduler job.
     *
     * Works for about 10 seconds, then hands the rest of the queue to the next run.
     */
    function pms_rebuild_restricted_post_lists() {

        $deadline = time() + 10;

        do {
            // Requests add to the queue while this runs, so the copy cached in this process is not enough.
            wp_cache_delete( 'pms_restricted_post_query_rebuild_queue', 'options' );
            $queue = get_option( 'pms_restricted_post_query_rebuild_queue', array() );

            if ( empty( $queue ) || ! is_array( $queue ) )
                return;

            $visitor_key = (string) key( $queue );
            $user_id     = (int) $queue[ $visitor_key ];

            // Taken out first. A build that fails must not keep the other visitor types waiting behind it.
            unset( $queue[ $visitor_key ] );
            update_option( 'pms_restricted_post_query_rebuild_queue', $queue, false );

            if ( ! pms_build_restricted_post_list( $visitor_key, $user_id, $deadline ) ) {
                $queue[ $visitor_key ] = $user_id;
                update_option( 'pms_restricted_post_query_rebuild_queue', $queue, false );
                break;
            }
        } while ( time() < $deadline );

        if ( ! empty( $queue ) && function_exists( 'as_enqueue_async_action' ) )
            as_enqueue_async_action( 'pms_rebuild_restricted_post_lists', array(), 'pms_content_restriction' );
    }
    add_action( 'pms_rebuild_restricted_post_lists', 'pms_rebuild_restricted_post_lists' );

    /**
     * Builds and stores the restricted-ID list of one visitor type, checking every candidate as the given user.
     *
     * A build that runs out of time stores the candidates it has left and continues with those on the next call.
     *
     * @param string $visitor_key Visitor type.
     * @param int    $user_id     A user of that type, 0 for logged-out visitors.
     * @param int    $deadline    Unix time to stop at.
     * @return bool False when the build stopped at the deadline and has to continue.
     */
    function pms_build_restricted_post_list( $visitor_key, $user_id, $deadline ) {

        $previous_user_id = get_current_user_id();

        wp_set_current_user( $user_id );

        try {
            // The user changed plan, was deleted or sees everything now. A visitor of this type queues the list again.
            if ( pms_restricted_visitor_cache_key() !== $visitor_key || pms_current_user_bypasses_content_restriction() )
                return true;

            pms_reset_restriction_result_caches();

            $version  = pms_restricted_post_query_cache_version();
            $progress = get_transient( 'pms_cr_progress_' . $visitor_key );

            if ( ! is_array( $progress ) || ! isset( $progress['version'], $progress['todo'], $progress['ids'] ) || $progress['version'] !== $version || ! is_array( $progress['todo'] ) || ! is_array( $progress['ids'] ) )
                $progress = array( 'version' => $version, 'todo' => pms_get_restrictable_post_ids(), 'ids' => array() );

            while ( ! empty( $progress['todo'] ) ) {
                $chunk = array_splice( $progress['todo'], 0, 100 );

                _prime_post_caches( $chunk, true, true );

                foreach ( $chunk as $post_id ) {
                    if ( pms_is_post_restricted( $post_id ) )
                        $progress['ids'][] = (int) $post_id;
                }

                if ( time() >= $deadline && ! empty( $progress['todo'] ) ) {
                    set_transient( 'pms_cr_progress_' . $visitor_key, $progress, HOUR_IN_SECONDS );
                    return false;
                }
            }

            // Kept as long as pms_load_restricted_post_list() would use it.
            set_transient( 'pms_cr_list_' . $visitor_key, array( 'version' => $version, 'built' => time(), 'ids' => $progress['ids'] ), 2 * HOUR_IN_SECONDS + pms_restricted_post_list_grace_period() );
            delete_transient( 'pms_cr_progress_' . $visitor_key );

            return true;
        } finally {
            wp_set_current_user( $previous_user_id );
        }
    }

    /**
     * Adds the current visitor's restricted IDs to a query and marks it for the result check.
     *
     * Lists of more than 500 IDs stay out of post__not_in. pms_exclude_restricted_posts_where() applies those.
     * A query that suppresses filters gets the whole list in post__not_in, because neither that filter nor
     * pms_remove_restricted_posts_from_results() runs on it. That query, a query for IDs only and a search need
     * a current list, see pms_query_restricted_post_ids().
     *
     * The marker pms_exclude_restricted_ids is 2 for a query that needs a current list and 1 for any other, so that
     * pms_exclude_restricted_posts_where() applies the same IDs this function chose.
     *
     * @param array $query_args Query arguments.
     * @return array
     */
    function pms_merge_restricted_exclusion( $query_args ) {

        // WordPress filters neither the results of a query for IDs only nor those of a query that suppresses filters.
        // A search counts its matches before its results are filtered, so the count tells whether a restricted post holds the term.
        // The list is all that hides restricted posts from such a query, so it is built now when it is not current.
        $has_search_term    = isset( $query_args['s'] ) && is_scalar( $query_args['s'] ) && strlen( (string) $query_args['s'] ) > 0;
        $needs_current_list = ! empty( $query_args['suppress_filters'] ) || ( isset( $query_args['fields'] ) && in_array( $query_args['fields'], array( 'ids', 'id=>parent' ), true ) ) || $has_search_term;

        $restricted_ids = pms_query_restricted_post_ids( $needs_current_list );

        $query_args['pms_exclude_restricted_ids'] = $needs_current_list ? 2 : 1;

        if ( count( $restricted_ids ) > 500 && empty( $query_args['suppress_filters'] ) )
            return $query_args;

        if ( empty( $restricted_ids ) )
            return $query_args;

        if ( ! isset( $query_args['post__not_in'] ) || ! is_array( $query_args['post__not_in'] ) )
            $query_args['post__not_in'] = array();

        $query_args['post__not_in'] = array_merge( $query_args['post__not_in'], $restricted_ids );

        return $query_args;
    }

    /**
     * Excludes the restricted IDs from a marked query that post__not_in cannot cover: a list too long for it,
     * or a query for p or post__in, where WordPress ignores post__not_in.
     *
     * @param string   $where WHERE clause.
     * @param WP_Query $query Query.
     * @return string
     */
    function pms_exclude_restricted_posts_where( $where, $query ) {

        if ( ! $query->get( 'pms_exclude_restricted_ids' ) )
            return $where;

        $restricted_ids = pms_query_restricted_post_ids( 2 === (int) $query->get( 'pms_exclude_restricted_ids' ) );

        if ( count( $restricted_ids ) <= 500 && ! $query->get( 'p' ) && ! $query->get( 'post__in' ) )
            return $where;

        global $wpdb;

        foreach ( array_chunk( $restricted_ids, 500 ) as $chunk ) {
            $where .= " AND {$wpdb->posts}.ID NOT IN ( " . implode( ',', array_map( 'intval', $chunk ) ) . ' )';
        }

        return $where;
    }
    add_filter( 'posts_where', 'pms_exclude_restricted_posts_where', 20, 2 );

    /**
     * Removes the posts the current visitor cannot see from the results of a marked query.
     *
     * The cached ID lists keep the pages full, but they can miss a post: a rule the cache was not told about,
     * a restriction added by a filter, a post published after the list was built. This check is not cached,
     * so a missed post leaves a shorter page and stays hidden.
     *
     * It runs on the_posts, after core adds sticky posts to the results. WordPress applies no filter to the
     * results of a query for IDs only, or of one that suppresses filters. pms_merge_restricted_exclusion()
     * gives those a current list instead.
     *
     * @param WP_Post[]     $posts Query results.
     * @param WP_Query|null $query Query. Missing when other code applies the_posts with one argument.
     * @return WP_Post[]
     */
    function pms_remove_restricted_posts_from_results( $posts, $query = null ) {

        if ( empty( $posts ) || ! is_array( $posts ) || ! $query instanceof WP_Query || ! $query->get( 'pms_exclude_restricted_ids' ) )
            return $posts;

        foreach ( $posts as $key => $post ) {
            if ( isset( $post->ID ) && pms_is_post_restricted( $post->ID ) )
                unset( $posts[ $key ] );
        }

        return array_values( $posts );
    }
    add_filter( 'the_posts', 'pms_remove_restricted_posts_from_results', 10, 2 );

    /**
     * Cache generation for the restrictable post ID list.
     *
     * A new unique value for every change, not a counter: two requests that change restrictions at the same
     * time must not arrive at the same value, or a list built in between would pass for current.
     *
     * @return string
     */
    function pms_restricted_post_query_cache_version() {

        $state = pms_restricted_post_query_cache_state();

        return $state['version'];
    }

    /**
     * The cache generation and the times of its latest changes.
     *
     * @return array {
     *     @type string $version  Current generation.
     *     @type int[]  $replaced Unix time each recent generation was replaced at, keyed by generation.
     * }
     */
    function pms_restricted_post_query_cache_state() {

        $state = get_option( 'pms_restricted_post_query_cache_version', array() );

        // A plain number is what this option held before the change times were kept.
        if ( ! is_array( $state ) )
            $state = array( 'version' => $state );

        return array(
            'version'  => isset( $state['version'] ) && is_scalar( $state['version'] ) && '' !== (string) $state['version'] ? (string) $state['version'] : '1',
            'replaced' => isset( $state['replaced'] ) && is_array( $state['replaced'] ) ? $state['replaced'] : array(),
        );
    }

    /**
     * When a list built for the given generation went out of date.
     *
     * @param string $list_version Generation the list was built for.
     * @return int Unix time, 0 when that is longer ago than the times kept.
     */
    function pms_restricted_post_list_out_of_date_since( $list_version ) {

        $state = pms_restricted_post_query_cache_state();

        return isset( $state['replaced'][ $list_version ] ) ? (int) $state['replaced'][ $list_version ] : 0;
    }

    /**
     * Meta keys that change which posts the query exclusion considers.
     *
     * @return string[]
     */
    function pms_restriction_query_meta_keys() {

        return array(
            'pms-content-restrict-user-status',
            'pms-content-restrict-subscription-plan',
            'pms-content-restrict-all-subscription-plans',
            'pms_nr_of_rules',
            'pms_subscription_plan_status',
            'pms-content-dripping-rules',
            'pms_content_dripping_set_subscription_plan',
            'pms_content_dripping_set_status',
        );
    }

    /**
     * Whether this meta key changes the restrictable post list.
     *
     * @param string $meta_key Meta key.
     * @return bool
     */
    function pms_is_restriction_query_meta_key( $meta_key ) {

        if ( in_array( $meta_key, pms_restriction_query_meta_keys(), true ) )
            return true;

        return strpos( (string) $meta_key, 'pms_content_rule_' ) === 0;
    }

    function pms_flush_restricted_post_query_cache() {

        // Another request may have changed the option since this one read it.
        wp_cache_delete( 'pms_restricted_post_query_cache_version', 'options' );

        $state = pms_restricted_post_query_cache_state();
        $now   = time();

        $state['replaced'][ $state['version'] ] = $now;
        $state['version']                       = uniqid( '', true );

        // The times only serve the grace period. Older ones go, and so do all but the latest 50.
        foreach ( $state['replaced'] as $version => $time ) {
            if ( $time < $now - pms_restricted_post_list_grace_period() )
                unset( $state['replaced'][ $version ] );
        }

        $state['replaced'] = array_slice( $state['replaced'], -50, null, true );

        update_option( 'pms_restricted_post_query_cache_version', $state, false );
    }

    /**
     * Bumps the cache when restriction meta is written, including writes that happen after save_post.
     *
     * @param int|int[] $meta_id   Unused.
     * @param int       $object_id Post ID.
     * @param string    $meta_key  Meta key.
     */
    function pms_flush_restricted_post_query_cache_on_post_meta( $meta_id, $object_id, $meta_key ) {

        if ( ! pms_is_restriction_query_meta_key( $meta_key ) )
            return;

        if ( wp_is_post_revision( $object_id ) || wp_is_post_autosave( $object_id ) )
            return;

        pms_flush_restricted_post_query_cache();
    }

    /**
     * Bumps the cache when restriction meta is written on a term.
     *
     * @param int|int[] $meta_id  Unused.
     * @param int       $term_id  Unused.
     * @param string    $meta_key Meta key.
     */
    function pms_flush_restricted_post_query_cache_on_term_meta( $meta_id, $term_id, $meta_key ) {

        if ( ! pms_is_restriction_query_meta_key( $meta_key ) )
            return;

        pms_flush_restricted_post_query_cache();
    }

    /**
     * Remembers, before a post loses terms, whether it is on the candidate list.
     *
     * The answer is taken before the terms are gone and used by
     * pms_flush_restricted_post_query_cache_on_term_change() once they are removed.
     *
     * @param int    $object_id Post ID.
     * @param int[]  $tt_ids    Unused.
     * @param string $taxonomy  Taxonomy of the terms.
     */
    function pms_note_restrictable_post_before_terms_removed( $object_id, $tt_ids, $taxonomy ) {

        global $pms_restrictable_posts_losing_terms;

        // Taxonomies of users or links use the same hook, and their object IDs can equal a post ID.
        if ( ! is_object_in_taxonomy( get_post_type( $object_id ), $taxonomy ) )
            return;

        $pms_restrictable_posts_losing_terms[ (int) $object_id ] = pms_is_stored_restrictable_post( $object_id );
    }

    /**
     * Bumps the cache when a term is added to or removed from a post, if the post is on the candidate list or
     * the term carries a core restriction.
     *
     * A listed post may have left the term an add-on rule names. Core cannot tell which terms those are, so any
     * term change of a listed post refreshes the lists.
     *
     * @param int       $object_id Post ID.
     * @param int|int[] $tt_ids    The term taxonomy IDs added or removed.
     * @param string    $taxonomy  Taxonomy of the terms.
     */
    function pms_flush_restricted_post_query_cache_on_term_change( $object_id, $tt_ids, $taxonomy ) {

        global $pms_restrictable_posts_losing_terms;

        $object_id  = (int) $object_id;
        $was_listed = ! empty( $pms_restrictable_posts_losing_terms[ $object_id ] );

        unset( $pms_restrictable_posts_losing_terms[ $object_id ] );

        if ( ! is_object_in_taxonomy( get_post_type( $object_id ), $taxonomy ) || wp_is_post_revision( $object_id ) || wp_is_post_autosave( $object_id ) )
            return;

        if ( $was_listed || pms_is_stored_restrictable_post( $object_id ) ) {
            pms_flush_restricted_post_query_cache();
            return;
        }

        $tt_ids = array_values( array_filter( array_map( 'intval', (array) $tt_ids ) ) );

        if ( empty( $tt_ids ) )
            return;

        global $wpdb;

        $found = $wpdb->get_var( $wpdb->prepare(
            "SELECT tm.meta_id FROM {$wpdb->termmeta} tm
            INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
            WHERE tt.term_taxonomy_id IN ( " . implode( ',', $tt_ids ) . " )
            AND tm.meta_key IN ( %s, %s, %s ) AND tm.meta_value != '' LIMIT 1",
            array( 'pms-content-restrict-user-status', 'pms-content-restrict-subscription-plan', 'pms-content-restrict-all-subscription-plans' )
        ) );

        if ( $found )
            pms_flush_restricted_post_query_cache();
    }
    add_action( 'added_post_meta', 'pms_flush_restricted_post_query_cache_on_post_meta', 10, 3 );
    add_action( 'updated_post_meta', 'pms_flush_restricted_post_query_cache_on_post_meta', 10, 3 );
    add_action( 'deleted_post_meta', 'pms_flush_restricted_post_query_cache_on_post_meta', 10, 3 );
    add_action( 'added_term_meta', 'pms_flush_restricted_post_query_cache_on_term_meta', 10, 3 );
    add_action( 'updated_term_meta', 'pms_flush_restricted_post_query_cache_on_term_meta', 10, 3 );
    add_action( 'deleted_term_meta', 'pms_flush_restricted_post_query_cache_on_term_meta', 10, 3 );
    add_action( 'delete_term_relationships', 'pms_note_restrictable_post_before_terms_removed', 10, 3 );
    add_action( 'deleted_term_relationships', 'pms_flush_restricted_post_query_cache_on_term_change', 10, 3 );
    add_action( 'added_term_relationship', 'pms_flush_restricted_post_query_cache_on_term_change', 10, 3 );

    /* Exclude restricted posts and pages from the main queries like blog, archive and taxonomy pages. */
    add_action( 'pre_get_posts', 'pmsc_exclude_post_from_query', 40 );
    function pmsc_exclude_post_from_query( $query ) {

        // WordPress searches for any term with a length, "0" included.
        $search          = $query->get( 's' );
        $has_search_term = is_scalar( $search ) && strlen( (string) $search ) > 0;

        // A search term on a singular request turns its 404 into an answer about the post's content.
        if( !function_exists( 'pms_is_post_restricted' ) || is_admin() || ( is_singular() && ! $has_search_term ) )
            return;
        
        if( isset( $query->query_vars['wc_query'] ) && $query->query_vars['wc_query'] == 'product_query' )
            return;

        // Skip Ultimate Member queries. Not searches: any visitor can add these public query vars to one.
        if( ! $has_search_term && ( isset( $query->query_vars['um_action'] ) || isset( $query->query_vars['um_user'] ) ) )
            return;

        if( $query->is_main_query() || ( $query->is_search() && isset( $query->query_vars ) && isset( $query->query_vars['s'] ) ) ) {

            $previous_restricted_ids = $query->get( 'post__not_in' );
            if ( ! is_array( $previous_restricted_ids ) ) {
                $previous_restricted_ids = array();
            }

            $args = pms_merge_restricted_exclusion( array(
                'post__not_in'     => $previous_restricted_ids,
                'suppress_filters' => $query->get( 'suppress_filters' ),
                'fields'           => $query->get( 'fields' ),
                's'                => $query->get( 's' ),
            ) );

            $query->set( 'pms_exclude_restricted_ids', $args['pms_exclude_restricted_ids'] );
            $query->set( 'post__not_in', $args['post__not_in'] );
        }
    }

    //Remove restricted forums from the main bbPress query
    add_filter( 'bbp_after_has_forums_parse_args', 'pmsc_exclude_restricted_forums_from_main_query' );
    function pmsc_exclude_restricted_forums_from_main_query( $vars ) {
        if( !function_exists( 'pms_is_post_restricted' ) )
            return $vars;

        if ( ! isset( $vars['post__not_in'] ) || ! is_array( $vars['post__not_in'] ) )
            $vars['post__not_in'] = array();

        return pms_merge_restricted_exclusion( $vars );
    }

    //Alters the output of the query that displays the Category Archive (including Shop) pages, filtering the restricted products from the output
    add_action( 'pre_get_posts', 'pms_exclude_restricted_products_from_woocoommerce_category_queries', 11 );
    function pms_exclude_restricted_products_from_woocoommerce_category_queries( $query ) {
        if( is_admin() || !function_exists('pms_is_post_restricted') )
            return;

        $settings = get_option( 'pms_woocommerce_settings' );

        if( !isset( $settings['exclude_products_from_queries'] ) || $settings['exclude_products_from_queries'] != 1 )
            return;

        if( isset( $query->query_vars['wc_query'] ) && $query->query_vars['wc_query'] == 'product_query' ){

            remove_action( 'pre_get_posts', 'pms_exclude_restricted_products_from_woocoommerce_category_queries', 11 );

            $args = $query->query_vars;

            $args['suppress_filters'] = true;
            $args['posts_per_page']   = -1;

            $previous_restricted_ids = $query->get( 'post__not_in' );
            if ( ! is_array( $previous_restricted_ids ) ) {
                $previous_restricted_ids = array();
            }

            $transient_key = 'pms_content_restriction_products_query_' . md5( serialize( $args ) );
            if ( false === ( $products = get_transient( $transient_key ) ) ) {
                $products = wc_get_products( $args );
                set_transient( $transient_key, $products, 2 * HOUR_IN_SECONDS );
            }

            $product_ids = array();

            if( !empty( $products ) ){
                foreach ($products as $product) {
                    $product_ids[] = $product->get_id();
                }
    
                $restricted_ids = array_filter( $product_ids, 'pms_is_post_restricted' );
    
                $updated_restricted_ids = array_merge( $previous_restricted_ids, $restricted_ids );
                $query->set( 'post__not_in', $updated_restricted_ids );
            }

        }
    }

    //Alters the output of the [products] shortcode from WooCommerce, filtering restricted products from the output
    add_filter( 'woocommerce_shortcode_products_query', 'pmsc_exclude_restricted_products_from_woocoommerce_products_shortcode_queries' );
    function pmsc_exclude_restricted_products_from_woocoommerce_products_shortcode_queries( $query_args ) {
        if( !is_admin() && function_exists('pms_is_post_restricted') ) {
            $settings = get_option( 'pms_woocommerce_settings' );

            if( !isset( $settings['exclude_products_from_queries'] ) || $settings['exclude_products_from_queries'] != 1 )
                return $query_args;
    
            $posts_per_page = $query_args['posts_per_page'];

            $query_args['suppress_filters'] = true;
            $query_args['posts_per_page'] = '-1';

            $products = wc_get_products( $query_args );

            $query_args['posts_per_page'] = $posts_per_page;

            $product_ids = array();

            foreach ($products as $product) {
                $product_ids[] = $product->get_id();
            }

            $previous_restricted_ids = isset( $query_args['post__not_in'] ) ? $query_args['post__not_in'] : array();

            if ( ! is_array( $previous_restricted_ids ) ) {
                $previous_restricted_ids = array();
            }

            $restricted_ids = array_filter( $product_ids, 'pms_is_post_restricted' );
            $updated_restricted_ids = array_merge( $previous_restricted_ids, $restricted_ids );

            $query_args['post__not_in'] = $updated_restricted_ids;
        }

        return $query_args;
    }

    // Exclude restricted posts from Elementor
    add_filter( 'elementor/query/query_args', 'pmsc_exclude_posts_from_elementor' );
    function pmsc_exclude_posts_from_elementor( $query_args ) {

        // check if the form is being displayed in the Elementor editor
        $is_elementor_edit_mode = false;
        if( class_exists ( '\Elementor\Plugin' ) ){
            $is_elementor_edit_mode = \Elementor\Plugin::$instance->editor->is_edit_mode();
        }

        if ( !$is_elementor_edit_mode && !is_admin() && function_exists( 'pms_is_post_restricted' ) )
            $query_args = pms_merge_restricted_exclusion( $query_args );
        return $query_args;
    }

}
