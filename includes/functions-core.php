<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

    /**
     * Function that is a wrapper for default WP function get_post_meta,
     * but if provided only the $post_id will return an associative array with values,
     * not an associative array of array
     *
     * @param $post_id      - the ID of the post
     * @param $key          - the post meta key
     * @param $single
     *
     */
    function pms_get_post_meta( $post_id, $key = '', $single = false ) {

        if( empty( $key ) ) {
            $post_meta = get_post_meta( $post_id );

            foreach( $post_meta as $key => $value ) {
                $post_meta[$key] = $value[0];
            }

            return $post_meta;
        }

        return get_post_meta( $post_id, $key, $single );

    }


    /**
     * Function that returns all the users that are not members yet
     *
     * @return array
     *
     */
    function pms_get_users_non_members( $args = array() ) {

        global $wpdb;

        $defaults = array(
            'orderby' => 'ID',
            'offset'  => '',
            'limit'   => ''
        );

        $args = apply_filters( 'pms_get_users_non_members_args', wp_parse_args( $args, $defaults ), $args, $defaults );



        // Start query string
        $query_string = "SELECT DISTINCT {$wpdb->users}.ID, {$wpdb->users}.user_login, {$wpdb->users}.user_email  ";

        // Query string sections
        $query_from   = "FROM {$wpdb->users} ";
        $query_join   = "LEFT JOIN {$wpdb->prefix}pms_member_subscriptions ON {$wpdb->users}.ID = {$wpdb->prefix}pms_member_subscriptions.user_id ";

        $query_where  = "WHERE {$wpdb->prefix}pms_member_subscriptions.user_id is null OR ( {$wpdb->prefix}pms_member_subscriptions.status = 'abandoned' AND ( SELECT COUNT( {$wpdb->prefix}pms_member_subscriptions.user_id ) FROM {$wpdb->prefix}pms_member_subscriptions WHERE {$wpdb->prefix}pms_member_subscriptions.user_id = {$wpdb->users}.ID AND {$wpdb->prefix}pms_member_subscriptions.status != 'abandoned' ) = 0 ) ";

        $query_limit = '';
        if( !empty( $args['limit'] ) )
            $query_limit = "LIMIT " . $args['limit'] . " ";

        $query_offset = '';
        if( !empty( $args['offset'] ) )
            $query_offset = "OFFSET " . $args['offset'] . " ";


        // Concatenate the sections into the full query string
        $query_string .= $query_from . $query_join . $query_where . $query_limit . $query_offset;

        $results = $wpdb->get_results( $query_string, ARRAY_A );

        $users   = array();
        $blog_id = get_current_blog_id();

        if( !empty( $results ) ) {
            foreach( $results as $result ) {
                if( ( is_multisite() && is_user_member_of_blog( $result['ID'], $blog_id ) ) || !is_multisite() )
                    $users[] = array( 'id' => $result['ID'], 'username' => $result['user_login'], 'user_email' => $result['user_email'] );
            }
        }

        return apply_filters( 'pms_get_users_non_members', $users, $args );

    }


    /**
     * Handles errors in the front end
     *
     */
    function pms_errors() {
        static $wp_errors;

        return ( isset($wp_errors) ? $wp_errors : ( $wp_errors = new WP_Error( null, null, null ) ) );
    }


    /**
     * Handles success messages in front end
     *
     */
    function pms_success() {
        static $pms_success;

        return ( isset($pms_success) ? $pms_success : ( $pms_success = new PMS_Success( null, null ) ) );
    }


    /**
     * Save a message the next request can show, and return its token.
     *
     * The token goes in the query string. The message text stays on the server.
     *
     * @param string $message
     * @return string
     */
    function pms_store_redirect_message( $message ) {

        $message = (string) $message;

        // The same text always maps to one transient, so a login flood does not add a row per attempt.
        $token = substr( wp_hash( $message ), 0, 20 );

        set_transient( 'pms_redirect_message_' . $token, $message, 15 * MINUTE_IN_SECONDS );

        return $token;

    }


    /**
     * Message saved for a redirect token, or an empty string.
     *
     * @param mixed $token
     * @return string
     */
    function pms_get_redirect_message( $token ) {

        if ( ! is_string( $token ) || ! preg_match( '/\A[A-Za-z0-9]{20}\z/', $token ) )
            return '';

        $message = get_transient( 'pms_redirect_message_' . $token );

        if ( ! is_string( $message ) )
            return '';

        return $message;

    }


    /**
     * Turn square brackets into HTML entities so a later shortcode pass leaves them as text.
     *
     * do_shortcode() turns &#91; back into a bracket after the callback returns, so this uses &#091;.
     *
     * @param string $text
     * @return string
     */
    function pms_encode_shortcode_brackets( $text ) {

        return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), (string) $text );

    }


    /**
     * Checks to see if there are any success messages somewhere in the
     * URL and add them to the success object
     *
     */
    function pms_check_request_args_success_messages() {

        if( !isset($_REQUEST) )
            return;

        $use_gateway_message = isset( $_REQUEST['pmsscscd'] ) && ! isset( $_REQUEST['pmsscsmsg'] );

        // The code selects the notice. The message is a token for text this plugin stored.
        if( isset( $_REQUEST['pmsscscd'] ) && isset( $_REQUEST['pmsscsmsg'] ) && is_string( $_REQUEST['pmsscscd'] ) && is_string( $_REQUEST['pmsscsmsg'] ) ) {

            $message_code = sanitize_text_field( base64_decode( wp_unslash( $_REQUEST['pmsscscd'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $message      = sanitize_text_field( pms_get_redirect_message( sanitize_text_field( wp_unslash( $_REQUEST['pmsscsmsg'] ) ) ) );

            if ( $message !== '' )
                pms_success()->add( $message_code, $message );
            else
                // An empty lookup means the token expired. Build the notice from the gateway action.
                $use_gateway_message = true;

        }

        // If there is no message, but the code is present check to see for a gateway action present
        // and add messages
        if ( $use_gateway_message ) {

            $message_code = sanitize_text_field( base64_decode( $_REQUEST['pmsscscd'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

            if( !isset( $_REQUEST['pms_gateway_payment_action'] ) )
                return;

            $payment_action = sanitize_text_field( base64_decode( $_REQUEST['pms_gateway_payment_action'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

            if( isset( $_REQUEST['pms_gateway_payment_id'] ) ) {

                $payment_id = sanitize_text_field( base64_decode( $_REQUEST['pms_gateway_payment_id'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                $payment    = pms_get_payment( absint( $payment_id ) );

                // If status of the payment is completed add a success message
                if( $payment->status == 'completed' ) {

                    if( $payment_action == 'upgrade_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Congratulations, you have successfully upgraded your subscription.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'downgrade_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Congratulations, you have successfully downgraded your subscription.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'change_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Congratulations, you have successfully changed your subscription.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'renew_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Congratulations, you have successfully renewed your subscription.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'new_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Congratulations, you have successfully subscribed to our website.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'retry_payment' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Congratulations, you have successfully subscribed to our website.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                } elseif( $payment->status == 'pending' ) {

                    if( $payment_action == 'upgrade_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Thank you for your payment. The upgrade may take a while to be processed.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'downgrade_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Thank you for your payment. The downgrade may take a while to be processed.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'change_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Thank you for your payment. The plan change may take a while to be processed.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'renew_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Thank you for your payment. The renew may take a while to be processed.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'new_subscription' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Thank you for your payment. The subscription may take a while to get activated.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                    elseif( $payment_action == 'retry_payment' )
                        pms_success()->add( $message_code, apply_filters( 'pms_message_gateway_payment_action', __( 'Thank you for your payment. The subscription may take a while to get activated.', 'paid-member-subscriptions' ), $payment->status, $payment_action, $payment ) );

                }

            }

        }

    }
    add_action( 'init', 'pms_check_request_args_success_messages' );


    /**
     * Displays general errors at the top of the forms
     *
     */
    function pms_display_errors_form_general() {

        $form_error = pms_errors()->get_error_message( 'form_general' );

        if( empty( $form_error ) )
            return;

        echo '<div class="pms-form-errors-wrapper">';
            echo '<p>' . wp_kses_post( $form_error ) . '</p>';
        echo '</div>';

    }
    add_action( 'pms_register_form_top', 'pms_display_errors_form_general' );
    add_action( 'pms_new_subscription_form_top', 'pms_display_errors_form_general' );
    add_action( 'pms_upgrade_subscription_form_top', 'pms_display_errors_form_general' );
    add_action( 'pms_change_subscription_form_top', 'pms_display_errors_form_general' );
    add_action( 'pms_renew_subscription_form_bottom', 'pms_display_errors_form_general' );
    add_action( 'pms_retry_payment_form_top', 'pms_display_errors_form_general' );


    /**
     * Adds a hidden span with the text placeholder for the submit buttons while
     * processing the data
     *
     */
    function pms_add_hidden_submit_button_loading_placeholder_text() {

        echo '<span id="pms-submit-button-loading-placeholder-text" style="display: none;">' . esc_html( apply_filters( 'pms_submit_button_loading_placeholder_text', __( 'Processing. Please wait...', 'paid-member-subscriptions' ) ) ) . '</span>';

    }
    add_action( 'pms_register_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );
    add_action( 'pms_new_subscription_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );
    add_action( 'pms_upgrade_subscription_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );
    add_action( 'pms_change_subscription_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );
    add_action( 'pms_renew_subscription_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );
    add_action( 'pms_retry_payment_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );
    add_action( 'pms_ppe_confirm_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );
    add_action( 'pms_update_payment_method_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );
    add_action( 'pms_gift_subscription_form_bottom', 'pms_add_hidden_submit_button_loading_placeholder_text' );


    /**
     * Function that echoes the errors of a field
     *
     * @param array $field_errors - an array containing the errors
     *
     */
    function pms_display_field_errors( $field_errors = array(), $return = false ) {

        $output = '';

        if( !empty( $field_errors ) ) {
            $output = '<div class="pms_field-errors-wrapper">';

            foreach( $field_errors as $field_error ) {
                $output .= '<p>' . $field_error . '</p>';
            }

            $output .= '</div>';
        }

        if( $return )
            return wp_kses_post( $output );
        else
            echo wp_kses_post( $output );

    }


    /**
     * Function that echoes success messages
     *
     * @param array $messages - an array containing the messages
     *
     */
    function pms_display_success_messages( $messages = array(), $return = false ) {
        static $hasRun = false;

        $output = '';

        if ( !$hasRun ) {

            if( !empty( $messages ) ) {
                $output = '<div class="pms_success-messages-wrapper">';

                foreach( $messages as $message ) {
                    $output .= '<p><span class="pms-notice-title">' . __('SUCCESS! ', 'paid-member-subscriptions') . '</span>' . $message . '</p>';
                }

                $output .= '</div>';
            }
        }

        $hasRun = true;

        // KSES turns &#091; back into a bracket, so encode after it.
        $output = pms_encode_shortcode_brackets( wp_kses_post( $output ) );

        if( $return )
            return $output;

        echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post ran first, then brackets were encoded.

    }


    /**
     * Returns an array with the currency codes and their names
     *
     * @return array
     *
     */
    function pms_get_currencies() {

        $currencies = array(
            'USD' => __( 'US Dollar', 'paid-member-subscriptions' ),
            'EUR' => __( 'Euro', 'paid-member-subscriptions' ),
            'GBP' => __( 'Pound sterling', 'paid-member-subscriptions' ),
            'CAD' => __( 'Canadian dollar', 'paid-member-subscriptions' ),
            'AED' => __( 'United Arab Emirates dirham', 'paid-member-subscriptions' ),
            'AFN' => __( 'Afghan afghani', 'paid-member-subscriptions' ),
            'ALL' => __( 'Albanian lek', 'paid-member-subscriptions' ),
            'AMD' => __( 'Armenian dram', 'paid-member-subscriptions' ),
            'ANG' => __( 'Netherlands Antillean guilder', 'paid-member-subscriptions' ),
            'AOA' => __( 'Angolan kwanza', 'paid-member-subscriptions' ),
            'ARS' => __( 'Argentine peso', 'paid-member-subscriptions' ),
            'AUD' => __( 'Australian dollar', 'paid-member-subscriptions' ),
            'AWG' => __( 'Aruban florin', 'paid-member-subscriptions' ),
            'AZN' => __( 'Azerbaijani manat', 'paid-member-subscriptions' ),
            'BAM' => __( 'Bosnia and Herzegovina convertible mark', 'paid-member-subscriptions' ),
            'BBD' => __( 'Barbadian dollar', 'paid-member-subscriptions' ),
            'BDT' => __( 'Bangladeshi taka', 'paid-member-subscriptions' ),
            'BGN' => __( 'Bulgarian lev', 'paid-member-subscriptions' ),
            'BIF' => __( 'Burundian franc', 'paid-member-subscriptions' ),
            'BMD' => __( 'Bermudian dollar', 'paid-member-subscriptions' ),
            'BND' => __( 'Brunei dollar', 'paid-member-subscriptions' ),
            'BOB' => __( 'Bolivian boliviano', 'paid-member-subscriptions' ),
            'BRL' => __( 'Brazilian real', 'paid-member-subscriptions' ),
            'BSD' => __( 'Bahamian dollar', 'paid-member-subscriptions' ),
            'BWP' => __( 'Botswana pula', 'paid-member-subscriptions' ),
            'BZD' => __( 'Belize dollar', 'paid-member-subscriptions' ),
            'CDF' => __( 'Congolese franc', 'paid-member-subscriptions' ),
            'CHF' => __( 'Swiss franc', 'paid-member-subscriptions' ),
            'CLP' => __( 'Chilean peso', 'paid-member-subscriptions' ),
            'CNY' => __( 'Chinese yuan', 'paid-member-subscriptions' ),
            'COP' => __( 'Colombian peso', 'paid-member-subscriptions' ),
            'CRC' => __( 'Costa Rican col&oacute;n', 'paid-member-subscriptions' ),
            'CVE' => __( 'Cape Verdean escudo', 'paid-member-subscriptions' ),
            'CZK' => __( 'Czech koruna', 'paid-member-subscriptions' ),
            'DJF' => __( 'Djiboutian franc', 'paid-member-subscriptions' ),
            'DKK' => __( 'Danish krone', 'paid-member-subscriptions' ),
            'DOP' => __( 'Dominican peso', 'paid-member-subscriptions' ),
            'DZD' => __( 'Algerian dinar', 'paid-member-subscriptions' ),
            'EGP' => __( 'Egyptian pound', 'paid-member-subscriptions' ),
            'ERN' => __( 'Eritrean nakfa', 'paid-member-subscriptions' ),
            'ETB' => __( 'Ethiopian birr', 'paid-member-subscriptions' ),
            'FJD' => __( 'Fijian dollar', 'paid-member-subscriptions' ),
            'FKP' => __( 'Falkland Islands pound', 'paid-member-subscriptions' ),
            'GEL' => __( 'Georgian lari', 'paid-member-subscriptions' ),
            'GIP' => __( 'Gibraltar pound', 'paid-member-subscriptions' ),
            'GMD' => __( 'Gambian dalasi', 'paid-member-subscriptions' ),
            'GNF' => __( 'Guinean franc', 'paid-member-subscriptions' ),
            'GTQ' => __( 'Guatemalan quetzal', 'paid-member-subscriptions' ),
            'GYD' => __( 'Guyanese dollar', 'paid-member-subscriptions' ),
            'HKD' => __( 'Hong Kong dollar', 'paid-member-subscriptions' ),
            'HNL' => __( 'Honduran lempira', 'paid-member-subscriptions' ),
            'HRK' => __( 'Croatian kuna', 'paid-member-subscriptions' ),
            'HTG' => __( 'Haitian gourde', 'paid-member-subscriptions' ),
            'HUF' => __( 'Hungarian forint', 'paid-member-subscriptions' ),
            'IDR' => __( 'Indonesian rupiah', 'paid-member-subscriptions' ),
            'ILS' => __( 'Israeli new shekel', 'paid-member-subscriptions' ),
            'INR' => __( 'Indian rupee', 'paid-member-subscriptions' ),
            'ISK' => __( 'Icelandic kr&oacute;na', 'paid-member-subscriptions' ),
            'JMD' => __( 'Jamaican dollar', 'paid-member-subscriptions' ),
            'JPY' => __( 'Japanese yen', 'paid-member-subscriptions' ),
            'KES' => __( 'Kenyan shilling', 'paid-member-subscriptions' ),
            'KGS' => __( 'Kyrgyzstani som', 'paid-member-subscriptions' ),
            'KHR' => __( 'Cambodian riel', 'paid-member-subscriptions' ),
            'KMF' => __( 'Comorian franc', 'paid-member-subscriptions' ),
            'KRW' => __( 'South Korean won', 'paid-member-subscriptions' ),
            'KYD' => __( 'Cayman Islands dollar', 'paid-member-subscriptions' ),
            'KZT' => __( 'Kazakhstani tenge', 'paid-member-subscriptions' ),
            'LAK' => __( 'Lao kip', 'paid-member-subscriptions' ),
            'LBP' => __( 'Lebanese pound', 'paid-member-subscriptions' ),
            'LKR' => __( 'Sri Lankan rupee', 'paid-member-subscriptions' ),
            'LRD' => __( 'Liberian dollar', 'paid-member-subscriptions' ),
            'LSL' => __( 'Lesotho loti', 'paid-member-subscriptions' ),
            'MAD' => __( 'Moroccan dirham', 'paid-member-subscriptions' ),
            'MDL' => __( 'Moldovan leu', 'paid-member-subscriptions' ),
            'MGA' => __( 'Malagasy ariary', 'paid-member-subscriptions' ),
            'MKD' => __( 'Macedonian denar', 'paid-member-subscriptions' ),
            'MMK' => __( 'Burmese kyat', 'paid-member-subscriptions' ),
            'MNT' => __( 'Mongolian t&ouml;gr&ouml;g', 'paid-member-subscriptions' ),
            'MOP' => __( 'Macanese pataca', 'paid-member-subscriptions' ),
            'MUR' => __( 'Mauritian rupee', 'paid-member-subscriptions' ),
            'MVR' => __( 'Maldivian rufiyaa', 'paid-member-subscriptions' ),
            'MWK' => __( 'Malawian kwacha', 'paid-member-subscriptions' ),
            'MXN' => __( 'Mexican peso', 'paid-member-subscriptions' ),
            'MYR' => __( 'Malaysian ringgit', 'paid-member-subscriptions' ),
            'MZN' => __( 'Mozambican metical', 'paid-member-subscriptions' ),
            'NAD' => __( 'Namibian dollar', 'paid-member-subscriptions' ),
            'NGN' => __( 'Nigerian naira', 'paid-member-subscriptions' ),
            'NIO' => __( 'Nicaraguan c&oacute;rdoba', 'paid-member-subscriptions' ),
            'NOK' => __( 'Norwegian krone', 'paid-member-subscriptions' ),
            'NPR' => __( 'Nepalese rupee', 'paid-member-subscriptions' ),
            'NZD' => __( 'New Zealand dollar', 'paid-member-subscriptions' ),
            'PAB' => __( 'Panamanian balboa', 'paid-member-subscriptions' ),
            'PEN' => __( 'Sol', 'paid-member-subscriptions' ),
            'PGK' => __( 'Papua New Guinean kina', 'paid-member-subscriptions' ),
            'PHP' => __( 'Philippine peso', 'paid-member-subscriptions' ),
            'PKR' => __( 'Pakistani rupee', 'paid-member-subscriptions' ),
            'PLN' => __( 'Polish z&#x142;oty', 'paid-member-subscriptions' ),
            'PYG' => __( 'Paraguayan guaran&iacute;', 'paid-member-subscriptions' ),
            'QAR' => __( 'Qatari riyal', 'paid-member-subscriptions' ),
            'RON' => __( 'Romanian leu', 'paid-member-subscriptions' ),
            'RSD' => __( 'Serbian dinar', 'paid-member-subscriptions' ),
            'RUB' => __( 'Russian ruble', 'paid-member-subscriptions' ),
            'RWF' => __( 'Rwandan franc', 'paid-member-subscriptions' ),
            'SAR' => __( 'Saudi riyal', 'paid-member-subscriptions' ),
            'SBD' => __( 'Solomon Islands dollar', 'paid-member-subscriptions' ),
            'SCR' => __( 'Seychellois rupee', 'paid-member-subscriptions' ),
            'SEK' => __( 'Swedish krona', 'paid-member-subscriptions' ),
            'SGD' => __( 'Singapore dollar', 'paid-member-subscriptions' ),
            'SHP' => __( 'Saint Helena pound', 'paid-member-subscriptions' ),
            'SLL' => __( 'Sierra Leonean leone', 'paid-member-subscriptions' ),
            'SOS' => __( 'Somali shilling', 'paid-member-subscriptions' ),
            'SRD' => __( 'Surinamese dollar', 'paid-member-subscriptions' ),
            'SZL' => __( 'Swazi lilangeni', 'paid-member-subscriptions' ),
            'THB' => __( 'Thai baht', 'paid-member-subscriptions' ),
            'TJS' => __( 'Tajikistani somoni', 'paid-member-subscriptions' ),
            'TOP' => __( 'Tongan pa&#x2bb;anga', 'paid-member-subscriptions' ),
            'TRY' => __( 'Turkish lira', 'paid-member-subscriptions' ),
            'TTD' => __( 'Trinidad and Tobago dollar', 'paid-member-subscriptions' ),
            'TWD' => __( 'New Taiwan dollar', 'paid-member-subscriptions' ),
            'TZS' => __( 'Tanzanian shilling', 'paid-member-subscriptions' ),
            'UAH' => __( 'Ukrainian hryvnia', 'paid-member-subscriptions' ),
            'UGX' => __( 'Ugandan shilling', 'paid-member-subscriptions' ),
            'UYU' => __( 'Uruguayan peso', 'paid-member-subscriptions' ),
            'UZS' => __( 'Uzbekistani som', 'paid-member-subscriptions' ),
            'VND' => __( 'Vietnamese &#x111;&#x1ed3;ng', 'paid-member-subscriptions' ),
            'VUV' => __( 'Vanuatu vatu', 'paid-member-subscriptions' ),
            'WST' => __( 'Samoan t&#x101;l&#x101;', 'paid-member-subscriptions' ),
            'XAF' => __( 'Central African CFA franc', 'paid-member-subscriptions' ),
            'XCD' => __( 'East Caribbean dollar', 'paid-member-subscriptions' ),
            'XOF' => __( 'West African CFA franc', 'paid-member-subscriptions' ),
            'XPF' => __( 'CFP franc', 'paid-member-subscriptions' ),
            'YER' => __( 'Yemeni rial', 'paid-member-subscriptions' ),
            'ZAR' => __( 'South African rand', 'paid-member-subscriptions' ),
            'ZMW' => __( 'Zambian kwacha', 'paid-member-subscriptions' ),
        );

        return apply_filters( 'pms_currencies', $currencies );

    }


    /**
     * Given a currency code returns a string with the currency symbol as HTML entity
     *
     * @param string $currency_code
     *
     * @return string
     *
     */
    function pms_get_currency_symbol( $currency_code ) {

        $currencies = apply_filters('pms_currency_symbols',
            array(
                'AED' => '&#1583;.&#1573;', // ?
                'AFN' => '&#65;&#102;',
                'ALL' => '&#76;&#101;&#107;',
                'AMD' => '',
                'ANG' => '&#402;',
                'AOA' => '&#75;&#122;', // ?
                'ARS' => '&#36;',
                'AUD' => '&#36;',
                'AWG' => '&#402;',
                'AZN' => '&#1084;&#1072;&#1085;',
                'BAM' => '&#75;&#77;',
                'BBD' => '&#36;',
                'BDT' => '&#2547;', // ?
                'BGN' => '&#1083;&#1074;',
                'BHD' => '.&#1583;.&#1576;', // ?
                'BIF' => '&#70;&#66;&#117;', // ?
                'BMD' => '&#36;',
                'BND' => '&#36;',
                'BOB' => '&#36;&#98;',
                'BRL' => '&#82;&#36;',
                'BSD' => '&#36;',
                'BTN' => '&#78;&#117;&#46;', // ?
                'BWP' => '&#80;',
                'BYR' => '&#112;&#46;',
                'BZD' => '&#66;&#90;&#36;',
                'CAD' => '&#36;',
                'CDF' => '&#70;&#67;',
                'CHF' => '&#67;&#72;&#70;',
                'CLF' => '', // ?
                'CLP' => '&#36;',
                'CNY' => '&#165;',
                'COP' => '&#36;',
                'CRC' => '&#8353;',
                'CUP' => '&#8396;',
                'CVE' => '&#36;', // ?
                'CZK' => '&#75;&#269;',
                'DJF' => '&#70;&#100;&#106;', // ?
                'DKK' => '&#107;&#114;',
                'DOP' => '&#82;&#68;&#36;',
                'DZD' => '&#1583;&#1580;', // ?
                'EGP' => '&#163;',
                'ETB' => '&#66;&#114;',
                'EUR' => '&#8364;',
                'FJD' => '&#36;',
                'FKP' => '&#163;',
                'GBP' => '&#163;',
                'GEL' => '&#4314;', // ?
                'GHS' => '&#162;',
                'GIP' => '&#163;',
                'GMD' => '&#68;', // ?
                'GNF' => '&#70;&#71;', // ?
                'GTQ' => '&#81;',
                'GYD' => '&#36;',
                'HKD' => '&#36;',
                'HNL' => '&#76;',
                'HRK' => '&#107;&#110;',
                'HTG' => '&#71;', // ?
                'HUF' => '&#70;&#116;',
                'IDR' => '&#82;&#112;',
                'ILS' => '&#8362;',
                'INR' => '&#8377;',
                'IQD' => '&#1593;.&#1583;', // ?
                'IRR' => '&#65020;',
                'ISK' => '&#107;&#114;',
                'JEP' => '&#163;',
                'JMD' => '&#74;&#36;',
                'JOD' => '&#74;&#68;', // ?
                'JPY' => '&#165;',
                'KES' => '&#75;&#83;&#104;', // ?
                'KGS' => '&#1089;&#1086;&#1084;',
                'KHR' => '&#6107;',
                'KMF' => '&#67;&#70;', // ?
                'KPW' => '&#8361;',
                'KRW' => '&#8361;',
                'KWD' => '&#1583;.&#1603;', // ?
                'KYD' => '&#36;',
                'KZT' => '&#8376;',
                'LAK' => '&#8365;',
                'LBP' => '&#163;',
                'LKR' => '&#8360;',
                'LRD' => '&#36;',
                'LSL' => '&#76;', // ?
                'LTL' => '&#76;&#116;',
                'LVL' => '&#76;&#115;',
                'LYD' => '&#1604;.&#1583;', // ?
                'MAD' => '&#1583;.&#1605;.', //?
                'MDL' => '&#76;',
                'MGA' => '&#65;&#114;', // ?
                'MKD' => '&#1076;&#1077;&#1085;',
                'MMK' => '&#75;',
                'MNT' => '&#8366;',
                'MOP' => '&#77;&#79;&#80;&#36;', // ?
                'MRO' => '&#85;&#77;', // ?
                'MUR' => '&#8360;', // ?
                'MVR' => '.&#1923;', // ?
                'MWK' => '&#77;&#75;',
                'MXN' => '&#36;',
                'MYR' => '&#82;&#77;',
                'MZN' => '&#77;&#84;',
                'NAD' => '&#36;',
                'NGN' => '&#8358;',
                'NIO' => '&#67;&#36;',
                'NOK' => '&#107;&#114;',
                'NPR' => '&#8360;',
                'NZD' => '&#36;',
                'OMR' => '&#65020;',
                'PAB' => '&#66;&#47;&#46;',
                'PEN' => '&#83;&#47;&#46;',
                'PGK' => '&#75;', // ?
                'PHP' => '&#8369;',
                'PKR' => '&#8360;',
                'PLN' => '&#122;&#322;',
                'PYG' => '&#71;&#115;',
                'QAR' => '&#65020;',
                'RON' => '&#108;&#101;&#105;',
                'RSD' => '&#1044;&#1080;&#1085;&#46;',
                'RUB' => '&#1088;&#1091;&#1073;',
                'RWF' => '&#70;&#82;&#119;',
                'SAR' => '&#65020;',
                'SBD' => '&#36;',
                'SCR' => '&#8360;',
                'SDG' => '&#163;', // ?
                'SEK' => '&#107;&#114;',
                'SGD' => '&#36;',
                'SHP' => '&#163;',
                'SLL' => '&#76;&#101;', // ?
                'SOS' => '&#83;',
                'SRD' => '&#36;',
                'STD' => '&#68;&#98;', // ?
                'SVC' => '&#36;',
                'SYP' => '&#163;',
                'SZL' => '&#76;', // ?
                'THB' => '&#3647;',
                'TJS' => '&#84;&#74;&#83;', // ? TJS (guess)
                'TMT' => '&#109;',
                'TND' => '&#1583;.&#1578;',
                'TOP' => '&#84;&#36;',
                'TRY' => '&#8378;', // New Turkey Lira
                'TTD' => '&#36;',
                'TWD' => '&#78;&#84;&#36;',
                'TZS' => '',
                'UAH' => '&#8372;',
                'UGX' => '&#85;&#83;&#104;',
                'USD' => '&#36;',
                'UYU' => '&#36;&#85;',
                'UZS' => '&#115;&#111;&#699;&#109;',
                'VEF' => '&#66;&#115;',
                'VND' => '&#8363;',
                'VUV' => '&#86;&#84;',
                'WST' => '&#87;&#83;&#36;',
                'XAF' => '&#70;&#67;&#70;&#65;',
                'XCD' => '&#36;',
                'XDR' => '',
                'XOF' => '',
                'XPF' => '&#70;',
                'YER' => '&#65020;',
                'ZAR' => '&#82;',
                'ZMK' => '&#90;&#75;', // ?
                'ZWL' => '&#90;&#36;',
            )
        );

        $currency_symbol = ( isset( $currencies[$currency_code] ) ? $currencies[$currency_code] : $currency_code );

        return $currency_symbol;

    }


    /**
     * Function that returns an array with countries using country codes as keys
     *
     * @return array
     *
     */
    function pms_get_countries() {

        $country_array = apply_filters( 'pms_get_countries',
            array(
                ''	 => '',
                'AF' => __( 'Afghanistan', 'paid-member-subscriptions' ),
                'AX' => __( 'Aland Islands', 'paid-member-subscriptions' ),
                'AL' => __( 'Albania', 'paid-member-subscriptions' ),
                'DZ' => __( 'Algeria', 'paid-member-subscriptions' ),
                'AS' => __( 'American Samoa', 'paid-member-subscriptions' ),
                'AD' => __( 'Andorra', 'paid-member-subscriptions' ),
                'AO' => __( 'Angola', 'paid-member-subscriptions' ),
                'AI' => __( 'Anguilla', 'paid-member-subscriptions' ),
                'AQ' => __( 'Antarctica', 'paid-member-subscriptions' ),
                'AG' => __( 'Antigua and Barbuda', 'paid-member-subscriptions' ),
                'AR' => __( 'Argentina', 'paid-member-subscriptions' ),
                'AM' => __( 'Armenia', 'paid-member-subscriptions' ),
                'AW' => __( 'Aruba', 'paid-member-subscriptions' ),
                'AU' => __( 'Australia', 'paid-member-subscriptions' ),
                'AT' => __( 'Austria', 'paid-member-subscriptions' ),
                'AZ' => __( 'Azerbaijan', 'paid-member-subscriptions' ),
                'BS' => __( 'Bahamas', 'paid-member-subscriptions' ),
                'BH' => __( 'Bahrain', 'paid-member-subscriptions' ),
                'BD' => __( 'Bangladesh', 'paid-member-subscriptions' ),
                'BB' => __( 'Barbados', 'paid-member-subscriptions' ),
                'BY' => __( 'Belarus', 'paid-member-subscriptions' ),
                'BE' => __( 'Belgium', 'paid-member-subscriptions' ),
                'BZ' => __( 'Belize', 'paid-member-subscriptions' ),
                'BJ' => __( 'Benin', 'paid-member-subscriptions' ),
                'BM' => __( 'Bermuda', 'paid-member-subscriptions' ),
                'BT' => __( 'Bhutan', 'paid-member-subscriptions' ),
                'BO' => __( 'Bolivia', 'paid-member-subscriptions' ),
                'BQ' => __( 'Bonaire, Saint Eustatius and Saba', 'paid-member-subscriptions' ),
                'BA' => __( 'Bosnia and Herzegovina', 'paid-member-subscriptions' ),
                'BW' => __( 'Botswana', 'paid-member-subscriptions' ),
                'BV' => __( 'Bouvet Island', 'paid-member-subscriptions' ),
                'BR' => __( 'Brazil', 'paid-member-subscriptions' ),
                'IO' => __( 'British Indian Ocean Territory', 'paid-member-subscriptions' ),
                'VG' => __( 'British Virgin Islands', 'paid-member-subscriptions' ),
                'BN' => __( 'Brunei', 'paid-member-subscriptions' ),
                'BG' => __( 'Bulgaria', 'paid-member-subscriptions' ),
                'BF' => __( 'Burkina Faso', 'paid-member-subscriptions' ),
                'BI' => __( 'Burundi', 'paid-member-subscriptions' ),
                'KH' => __( 'Cambodia', 'paid-member-subscriptions' ),
                'CM' => __( 'Cameroon', 'paid-member-subscriptions' ),
                'CA' => __( 'Canada', 'paid-member-subscriptions' ),
                'CV' => __( 'Cape Verde', 'paid-member-subscriptions' ),
                'KY' => __( 'Cayman Islands', 'paid-member-subscriptions' ),
                'CF' => __( 'Central African Republic', 'paid-member-subscriptions' ),
                'TD' => __( 'Chad', 'paid-member-subscriptions' ),
                'CL' => __( 'Chile', 'paid-member-subscriptions' ),
                'CN' => __( 'China', 'paid-member-subscriptions' ),
                'CX' => __( 'Christmas Island', 'paid-member-subscriptions' ),
                'CC' => __( 'Cocos Islands', 'paid-member-subscriptions' ),
                'CO' => __( 'Colombia', 'paid-member-subscriptions' ),
                'KM' => __( 'Comoros', 'paid-member-subscriptions' ),
                'CK' => __( 'Cook Islands', 'paid-member-subscriptions' ),
                'CR' => __( 'Costa Rica', 'paid-member-subscriptions' ),
                'HR' => __( 'Croatia', 'paid-member-subscriptions' ),
                'CU' => __( 'Cuba', 'paid-member-subscriptions' ),
                'CW' => __( 'Curacao', 'paid-member-subscriptions' ),
                'CY' => __( 'Cyprus', 'paid-member-subscriptions' ),
                'CZ' => __( 'Czech Republic', 'paid-member-subscriptions' ),
                'CD' => __( 'Democratic Republic of the Congo', 'paid-member-subscriptions' ),
                'DK' => __( 'Denmark', 'paid-member-subscriptions' ),
                'DJ' => __( 'Djibouti', 'paid-member-subscriptions' ),
                'DM' => __( 'Dominica', 'paid-member-subscriptions' ),
                'DO' => __( 'Dominican Republic', 'paid-member-subscriptions' ),
                'TL' => __( 'East Timor', 'paid-member-subscriptions' ),
                'EC' => __( 'Ecuador', 'paid-member-subscriptions' ),
                'EG' => __( 'Egypt', 'paid-member-subscriptions' ),
                'SV' => __( 'El Salvador', 'paid-member-subscriptions' ),
                'GQ' => __( 'Equatorial Guinea', 'paid-member-subscriptions' ),
                'ER' => __( 'Eritrea', 'paid-member-subscriptions' ),
                'EE' => __( 'Estonia', 'paid-member-subscriptions' ),
                'ET' => __( 'Ethiopia', 'paid-member-subscriptions' ),
                'FK' => __( 'Falkland Islands', 'paid-member-subscriptions' ),
                'FO' => __( 'Faroe Islands', 'paid-member-subscriptions' ),
                'FJ' => __( 'Fiji', 'paid-member-subscriptions' ),
                'FI' => __( 'Finland', 'paid-member-subscriptions' ),
                'FR' => __( 'France', 'paid-member-subscriptions' ),
                'GF' => __( 'French Guiana', 'paid-member-subscriptions' ),
                'PF' => __( 'French Polynesia', 'paid-member-subscriptions' ),
                'TF' => __( 'French Southern Territories', 'paid-member-subscriptions' ),
                'GA' => __( 'Gabon', 'paid-member-subscriptions' ),
                'GM' => __( 'Gambia', 'paid-member-subscriptions' ),
                'GE' => __( 'Georgia', 'paid-member-subscriptions' ),
                'DE' => __( 'Germany', 'paid-member-subscriptions' ),
                'GH' => __( 'Ghana', 'paid-member-subscriptions' ),
                'GI' => __( 'Gibraltar', 'paid-member-subscriptions' ),
                'GR' => __( 'Greece', 'paid-member-subscriptions' ),
                'GL' => __( 'Greenland', 'paid-member-subscriptions' ),
                'GD' => __( 'Grenada', 'paid-member-subscriptions' ),
                'GP' => __( 'Guadeloupe', 'paid-member-subscriptions' ),
                'GU' => __( 'Guam', 'paid-member-subscriptions' ),
                'GT' => __( 'Guatemala', 'paid-member-subscriptions' ),
                'GG' => __( 'Guernsey', 'paid-member-subscriptions' ),
                'GN' => __( 'Guinea', 'paid-member-subscriptions' ),
                'GW' => __( 'Guinea-Bissau', 'paid-member-subscriptions' ),
                'GY' => __( 'Guyana', 'paid-member-subscriptions' ),
                'HT' => __( 'Haiti', 'paid-member-subscriptions' ),
                'HM' => __( 'Heard Island and McDonald Islands', 'paid-member-subscriptions' ),
                'HN' => __( 'Honduras', 'paid-member-subscriptions' ),
                'HK' => __( 'Hong Kong', 'paid-member-subscriptions' ),
                'HU' => __( 'Hungary', 'paid-member-subscriptions' ),
                'IS' => __( 'Iceland', 'paid-member-subscriptions' ),
                'IN' => __( 'India', 'paid-member-subscriptions' ),
                'ID' => __( 'Indonesia', 'paid-member-subscriptions' ),
                'IR' => __( 'Iran', 'paid-member-subscriptions' ),
                'IQ' => __( 'Iraq', 'paid-member-subscriptions' ),
                'IE' => __( 'Ireland', 'paid-member-subscriptions' ),
                'IM' => __( 'Isle of Man', 'paid-member-subscriptions' ),
                'IL' => __( 'Israel', 'paid-member-subscriptions' ),
                'IT' => __( 'Italy', 'paid-member-subscriptions' ),
                'CI' => __( 'Ivory Coast', 'paid-member-subscriptions' ),
                'JM' => __( 'Jamaica', 'paid-member-subscriptions' ),
                'JP' => __( 'Japan', 'paid-member-subscriptions' ),
                'JE' => __( 'Jersey', 'paid-member-subscriptions' ),
                'JO' => __( 'Jordan', 'paid-member-subscriptions' ),
                'KZ' => __( 'Kazakhstan', 'paid-member-subscriptions' ),
                'KE' => __( 'Kenya', 'paid-member-subscriptions' ),
                'KI' => __( 'Kiribati', 'paid-member-subscriptions' ),
                'XK' => __( 'Kosovo', 'paid-member-subscriptions' ),
                'KW' => __( 'Kuwait', 'paid-member-subscriptions' ),
                'KG' => __( 'Kyrgyzstan', 'paid-member-subscriptions' ),
                'LA' => __( 'Laos', 'paid-member-subscriptions' ),
                'LV' => __( 'Latvia', 'paid-member-subscriptions' ),
                'LB' => __( 'Lebanon', 'paid-member-subscriptions' ),
                'LS' => __( 'Lesotho', 'paid-member-subscriptions' ),
                'LR' => __( 'Liberia', 'paid-member-subscriptions' ),
                'LY' => __( 'Libya', 'paid-member-subscriptions' ),
                'LI' => __( 'Liechtenstein', 'paid-member-subscriptions' ),
                'LT' => __( 'Lithuania', 'paid-member-subscriptions' ),
                'LU' => __( 'Luxembourg', 'paid-member-subscriptions' ),
                'MO' => __( 'Macao', 'paid-member-subscriptions' ),
                'MK' => __( 'North Macedonia', 'paid-member-subscriptions' ),
                'MG' => __( 'Madagascar', 'paid-member-subscriptions' ),
                'MW' => __( 'Malawi', 'paid-member-subscriptions' ),
                'MY' => __( 'Malaysia', 'paid-member-subscriptions' ),
                'MV' => __( 'Maldives', 'paid-member-subscriptions' ),
                'ML' => __( 'Mali', 'paid-member-subscriptions' ),
                'MT' => __( 'Malta', 'paid-member-subscriptions' ),
                'MH' => __( 'Marshall Islands', 'paid-member-subscriptions' ),
                'MQ' => __( 'Martinique', 'paid-member-subscriptions' ),
                'MR' => __( 'Mauritania', 'paid-member-subscriptions' ),
                'MU' => __( 'Mauritius', 'paid-member-subscriptions' ),
                'YT' => __( 'Mayotte', 'paid-member-subscriptions' ),
                'MX' => __( 'Mexico', 'paid-member-subscriptions' ),
                'FM' => __( 'Micronesia', 'paid-member-subscriptions' ),
                'MD' => __( 'Moldova', 'paid-member-subscriptions' ),
                'MC' => __( 'Monaco', 'paid-member-subscriptions' ),
                'MN' => __( 'Mongolia', 'paid-member-subscriptions' ),
                'ME' => __( 'Montenegro', 'paid-member-subscriptions' ),
                'MS' => __( 'Montserrat', 'paid-member-subscriptions' ),
                'MA' => __( 'Morocco', 'paid-member-subscriptions' ),
                'MZ' => __( 'Mozambique', 'paid-member-subscriptions' ),
                'MM' => __( 'Myanmar', 'paid-member-subscriptions' ),
                'NA' => __( 'Namibia', 'paid-member-subscriptions' ),
                'NR' => __( 'Nauru', 'paid-member-subscriptions' ),
                'NP' => __( 'Nepal', 'paid-member-subscriptions' ),
                'NL' => __( 'Netherlands', 'paid-member-subscriptions' ),
                'NC' => __( 'New Caledonia', 'paid-member-subscriptions' ),
                'NZ' => __( 'New Zealand', 'paid-member-subscriptions' ),
                'NI' => __( 'Nicaragua', 'paid-member-subscriptions' ),
                'NE' => __( 'Niger', 'paid-member-subscriptions' ),
                'NG' => __( 'Nigeria', 'paid-member-subscriptions' ),
                'NU' => __( 'Niue', 'paid-member-subscriptions' ),
                'NF' => __( 'Norfolk Island', 'paid-member-subscriptions' ),
                'KP' => __( 'North Korea', 'paid-member-subscriptions' ),
                'MP' => __( 'Northern Mariana Islands', 'paid-member-subscriptions' ),
                'NO' => __( 'Norway', 'paid-member-subscriptions' ),
                'OM' => __( 'Oman', 'paid-member-subscriptions' ),
                'PK' => __( 'Pakistan', 'paid-member-subscriptions' ),
                'PW' => __( 'Palau', 'paid-member-subscriptions' ),
                'PS' => __( 'Palestinian Territory', 'paid-member-subscriptions' ),
                'PA' => __( 'Panama', 'paid-member-subscriptions' ),
                'PG' => __( 'Papua New Guinea', 'paid-member-subscriptions' ),
                'PY' => __( 'Paraguay', 'paid-member-subscriptions' ),
                'PE' => __( 'Peru', 'paid-member-subscriptions' ),
                'PH' => __( 'Philippines', 'paid-member-subscriptions' ),
                'PN' => __( 'Pitcairn', 'paid-member-subscriptions' ),
                'PL' => __( 'Poland', 'paid-member-subscriptions' ),
                'PT' => __( 'Portugal', 'paid-member-subscriptions' ),
                'PR' => __( 'Puerto Rico', 'paid-member-subscriptions' ),
                'QA' => __( 'Qatar', 'paid-member-subscriptions' ),
                'CG' => __( 'Republic of the Congo', 'paid-member-subscriptions' ),
                'RE' => __( 'Reunion', 'paid-member-subscriptions' ),
                'RO' => __( 'Romania', 'paid-member-subscriptions' ),
                'RU' => __( 'Russia', 'paid-member-subscriptions' ),
                'RW' => __( 'Rwanda', 'paid-member-subscriptions' ),
                'BL' => __( 'Saint Barthelemy', 'paid-member-subscriptions' ),
                'SH' => __( 'Saint Helena', 'paid-member-subscriptions' ),
                'KN' => __( 'Saint Kitts and Nevis', 'paid-member-subscriptions' ),
                'LC' => __( 'Saint Lucia', 'paid-member-subscriptions' ),
                'MF' => __( 'Saint Martin', 'paid-member-subscriptions' ),
                'PM' => __( 'Saint Pierre and Miquelon', 'paid-member-subscriptions' ),
                'VC' => __( 'Saint Vincent and the Grenadines', 'paid-member-subscriptions' ),
                'WS' => __( 'Samoa', 'paid-member-subscriptions' ),
                'SM' => __( 'San Marino', 'paid-member-subscriptions' ),
                'ST' => __( 'Sao Tome and Principe', 'paid-member-subscriptions' ),
                'SA' => __( 'Saudi Arabia', 'paid-member-subscriptions' ),
                'SN' => __( 'Senegal', 'paid-member-subscriptions' ),
                'RS' => __( 'Serbia', 'paid-member-subscriptions' ),
                'SC' => __( 'Seychelles', 'paid-member-subscriptions' ),
                'SL' => __( 'Sierra Leone', 'paid-member-subscriptions' ),
                'SG' => __( 'Singapore', 'paid-member-subscriptions' ),
                'SX' => __( 'Sint Maarten', 'paid-member-subscriptions' ),
                'SK' => __( 'Slovakia', 'paid-member-subscriptions' ),
                'SI' => __( 'Slovenia', 'paid-member-subscriptions' ),
                'SB' => __( 'Solomon Islands', 'paid-member-subscriptions' ),
                'SO' => __( 'Somalia', 'paid-member-subscriptions' ),
                'ZA' => __( 'South Africa', 'paid-member-subscriptions' ),
                'GS' => __( 'South Georgia and the South Sandwich Islands', 'paid-member-subscriptions' ),
                'KR' => __( 'South Korea', 'paid-member-subscriptions' ),
                'SS' => __( 'South Sudan', 'paid-member-subscriptions' ),
                'ES' => __( 'Spain', 'paid-member-subscriptions' ),
                'LK' => __( 'Sri Lanka', 'paid-member-subscriptions' ),
                'SD' => __( 'Sudan', 'paid-member-subscriptions' ),
                'SR' => __( 'Suriname', 'paid-member-subscriptions' ),
                'SJ' => __( 'Svalbard and Jan Mayen', 'paid-member-subscriptions' ),
                'SZ' => __( 'Swaziland', 'paid-member-subscriptions' ),
                'SE' => __( 'Sweden', 'paid-member-subscriptions' ),
                'CH' => __( 'Switzerland', 'paid-member-subscriptions' ),
                'SY' => __( 'Syria', 'paid-member-subscriptions' ),
                'TW' => __( 'Taiwan', 'paid-member-subscriptions' ),
                'TJ' => __( 'Tajikistan', 'paid-member-subscriptions' ),
                'TZ' => __( 'Tanzania', 'paid-member-subscriptions' ),
                'TH' => __( 'Thailand', 'paid-member-subscriptions' ),
                'TG' => __( 'Togo', 'paid-member-subscriptions' ),
                'TK' => __( 'Tokelau', 'paid-member-subscriptions' ),
                'TO' => __( 'Tonga', 'paid-member-subscriptions' ),
                'TT' => __( 'Trinidad and Tobago', 'paid-member-subscriptions' ),
                'TN' => __( 'Tunisia', 'paid-member-subscriptions' ),
                'TR' => __( 'Turkey', 'paid-member-subscriptions' ),
                'TM' => __( 'Turkmenistan', 'paid-member-subscriptions' ),
                'TC' => __( 'Turks and Caicos Islands', 'paid-member-subscriptions' ),
                'TV' => __( 'Tuvalu', 'paid-member-subscriptions' ),
                'VI' => __( 'U.S. Virgin Islands', 'paid-member-subscriptions' ),
                'UG' => __( 'Uganda', 'paid-member-subscriptions' ),
                'UA' => __( 'Ukraine', 'paid-member-subscriptions' ),
                'AE' => __( 'United Arab Emirates', 'paid-member-subscriptions' ),
                'GB' => __( 'United Kingdom', 'paid-member-subscriptions' ),
                'US' => __( 'United States', 'paid-member-subscriptions' ),
                'UM' => __( 'United States Minor Outlying Islands', 'paid-member-subscriptions' ),
                'UY' => __( 'Uruguay', 'paid-member-subscriptions' ),
                'UZ' => __( 'Uzbekistan', 'paid-member-subscriptions' ),
                'VU' => __( 'Vanuatu', 'paid-member-subscriptions' ),
                'VA' => __( 'Vatican', 'paid-member-subscriptions' ),
                'VE' => __( 'Venezuela', 'paid-member-subscriptions' ),
                'VN' => __( 'Vietnam', 'paid-member-subscriptions' ),
                'WF' => __( 'Wallis and Futuna', 'paid-member-subscriptions' ),
                'EH' => __( 'Western Sahara', 'paid-member-subscriptions' ),
                'YE' => __( 'Yemen', 'paid-member-subscriptions' ),
                'ZM' => __( 'Zambia', 'paid-member-subscriptions' ),
                'ZW' => __( 'Zimbabwe', 'paid-member-subscriptions' ),
            )
        );

        return $country_array;
    }



    /**
     * Function that returns the current user id or the current user that is edited in front-end
     * edit profile when an admin is editing
     *
     * @return int
     *
     */
    function pms_get_current_user_id() {
        if( isset( $_GET['edit_user'] ) && !empty( $_GET['edit_user'] ) && current_user_can('edit_users') )
            return absint( $_GET['edit_user'] );
        else
            return get_current_user_id();
    }


    /**
     * Get currency saved in the settings page
     *
     * @return string
     *
     */
    function pms_get_active_currency() {

        $settings = get_option( 'pms_payments_settings' );

        return !empty( $settings['currency'] ) ? $settings['currency'] : 'USD';

    }

    /**
     * Get currencies that use whole units
     *
     * @return array
     */
    function pms_get_zero_decimal_currencies() {

        return array(
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'
        );

    }

    /**
     * Check if the currency uses whole units
     *
     * @param string $currency
     *
     * @return bool
     */
    function pms_is_zero_decimal_currency( $currency = '' ) {

        if( empty( $currency ) )
            $currency = pms_get_active_currency();

        return in_array( strtoupper( $currency ), pms_get_zero_decimal_currencies() );

    }

    /**
     * Round an amount for the given currency
     *
     * @param float|int $amount
     * @param string    $currency
     *
     * @return float|int
     */
    function pms_round_currency_amount( $amount = 0, $currency = '' ) {

        if( pms_is_zero_decimal_currency( $currency ) )
            return round( $amount );

        return round( $amount, 2 );

    }


    /*
     * Wrapper function for WordPress's default paginate links
     *
     */
    function pms_paginate_links( $args = array() ) {

        if( $args['total'] == 1 )
            return '';

        $output = '<p ' . ( !empty( $args['id'] ) ? 'id="' . esc_attr( $args['id'] ) . '"' : '' ) . ' class="pms-pagination">';
            $output .= paginate_links( $args );
        $output .= '</p>';

        return $output;

    }


    /*
     * Modify the logout url to redirect to current page if the user is in the front-end
     * and logs out
     *
     */
    function pms_logout_redirect_url( $logout_url, $redirect ) {

        $current_page = pms_get_current_page_url();

        // Do nothing if there's already a redirect in place
        if( !empty( $redirect ) )
            return $logout_url;

        // Do nothing if we're in an admin page
        if( strpos( $current_page, 'wp-admin' ) !== false )
            return $logout_url;

        $logout_url = add_query_arg( array( 'redirect_to' => urlencode( esc_url( $current_page ) ) ), $logout_url );

        return $logout_url;

    }
    add_filter( 'logout_url', 'pms_logout_redirect_url', 10, 2 );


    /**
     * Function that moves corresponding discount codes for payments (previously saved in "pms_payment_id_discount_code" option - until version 1.1.6) to the PMS Payments table under the "discount_code" column
     *
     */
    function pms_move_previous_discount_codes_in_payments_table(){

        $payment_discount_array = get_option( 'pms_payment_id_discount_code', array() );

        if ( !empty($payment_discount_array) ) {

            foreach ($payment_discount_array as $payment_id => $discount_code) {
                if (class_exists('PMS_Payment')) {
                    $payment = new PMS_Payment($payment_id);
                    $payment->update(array('discount_code' => $discount_code));
                }
            }

            delete_option('pms_payment_id_discount_code');
        }

    }
    add_action( 'pms_update_check' , 'pms_move_previous_discount_codes_in_payments_table');

    /**
     * Returns a formatted string for the price and currency
     *
     * @param int $price
     * @param string $currency
     * @param array $args
     *
     * @return string
     *
     */
    function pms_format_price( $price = 0, $currency = '', $args = array() ) {

        $settings = get_option( 'pms_payments_settings' );

        $currency_code = empty( $currency ) ? pms_get_active_currency() : $currency;
        $currency      = pms_get_currency_symbol( $currency_code );

        // Whole-unit currencies should not display decimal places
        $decimals = pms_is_zero_decimal_currency( $currency_code ) ? 0 : 2;

        // format number based on current locale
        $price = number_format_i18n( (float)$price, $decimals );

        // remove any decimal 0s that are irrelevant; will match: x,00, x.00 and also x,10 or x.10
        if( $decimals > 0 && ( ( !isset( $settings['price-display-format'] ) && apply_filters( 'pms_format_price_trim_zeroes', true ) ) || ( isset( $settings['price-display-format'] ) && $settings['price-display-format'] == 'without_insignificant_zeroes' ) ) )
            $price = preg_replace('/(\.|\,)?0*$/', '', $price);

        // filter clean price that can be altered, no HTML
        $price = apply_filters( 'pms_format_price_before_html', $price, $currency, $args );

        $price    = ( !empty( $args['before_price'] ) && !empty( $args['after_price'] ) ? $args['before_price'] . $price . $args['after_price'] : $price );
        $currency = ( !empty( $args['before_currency'] ) && !empty( $args['after_currency'] ) ? $args['before_currency'] . $currency . $args['after_currency'] : $currency );

        // maybe add a space between price and currency
        $separator = isset( $settings['currency_position'] ) && ( $settings['currency_position'] == 'before_with_space' || $settings['currency_position'] == 'after_with_space' ) ? ' ' : '';

        $output = ( !isset( $settings['currency_position'] ) || ( isset( $settings['currency_position'] ) && ( $settings['currency_position'] == 'after' || $settings['currency_position'] == 'after_with_space' ) ) ? $price . $separator . $currency : $currency . $separator . $price );

        return apply_filters( 'pms_format_price', $output, $price, $currency, $args );

    }

    /**
     * Returns the Register Success Page from the settings.
     *
     * @since 1.7.8
     * @return string     Either page URL or empty string.
     */
    function pms_get_register_success_url() {

        $settings = get_option( 'pms_general_settings' );

        if ( isset( $settings['register_success_page'] ) && $settings['register_success_page'] != -1 )
            return get_permalink( $settings['register_success_page'] );

        return '';
    }


    /**
     * Returns the Currency Position setting.
     *
     * @since 1.7.8
     * @return string   Currency position.
     */
    function pms_get_currency_position() {

        $settings = get_option( 'pms_payments_settings' );

        if ( isset( $settings['currency_position'] ) )
            return $settings['currency_position'];

        return 'after';
    }

    /**
     * Determines if the current website was already initialized by looking at a database option.
     * This is used to prevent the PSP cron from being registered and causing double payments when the website is duplicated.
     *
     * @return bool
     */
    function pms_website_was_previously_initialized(){

        if( apply_filters( 'pms_disable_cloned_website_check', false ) )
            return false;

        if( !function_exists( 'password_hash' ) )
            return false;

        $payments_home_url = get_option( 'pms_payments_home_url', false );

        if( $payments_home_url === false ){

            update_option( 'pms_payments_home_url', password_hash( home_url(), PASSWORD_DEFAULT ) );

        } else {

            if( !password_verify( home_url(), $payments_home_url ) )
                return true;

        }

        return false;

    }

    function pms_remove_psp_restriction( $value, $old_value ){

        if( isset( $value['test_mode'] ) && $value['test_mode'] == '1' && !isset( $old_value['test_mode'] ) ){
            delete_option( 'pms_payments_home_url' );

            $user_id = get_current_user_id();

            if( !empty( $user_id ) )
                add_user_meta( $user_id, 'pms_psp_disabled_dismiss_notification', 'true', true );
        }

        return $value;

    }

    function pms_is_psp_gateway_enabled(){

        $payments_settings = get_option( 'pms_payments_settings', array() );

        if( empty( $payments_settings ) || empty( $payments_settings['active_pay_gates'] ) )
            return false;

        $gateways = [
            'stripe',
            'stripe_intents',
            'stripe_connect',
            'paypal_connect',
            'authorize_net',
        ];

        foreach( $gateways as $gateway ){
            if( in_array( $gateway, $payments_settings['active_pay_gates'] ) ){
                return true;
            }
        }

        // Separate check for PayPal Express
        if( in_array( 'paypal_express', $payments_settings['active_pay_gates'] ) && isset( $payments_settings['gateways']['paypal'] ) && isset( $payments_settings['gateways']['paypal']['reference_transactions'] ) && $payments_settings['gateways']['paypal']['reference_transactions'] == '1' )
            return true;

        return false;
    }

    add_action( 'admin_init', 'pms_admin_general_notices', 9 );
    function pms_admin_general_notices(){

        $payments_settings = get_option( 'pms_payments_settings', array() );

        if( pms_website_was_previously_initialized() && pms_is_psp_gateway_enabled() ) {

            $message = sprintf( __( 'It looks like this website is a clone of another one. In order to not generate errors like double payments, the Plugin Scheduled Payments functionality from <strong>Paid Member Subscriptions</strong> has been disabled. %sLearn More%s', 'paid-member-subscriptions' ), '<a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/settings/payments/#Duplicate_Website_Message" target="_blank">', '</a><br>' ) ;
            $message .= __( 'In order to restore it, you need to put the plugin into <strong>Test Mode</strong>.', 'paid-member-subscriptions' );

            if( isset( $_REQUEST['page'] ) && $_REQUEST['page'] === 'pms-settings-page' ) {

                new PMS_Add_General_Notices( 'pms_psp_disabled_on_pms_pages',
                    $message,
                    'notice-warning');

            } else {

                new PMS_Add_General_Notices( 'pms_psp_disabled',
                    sprintf( $message . __( ' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . wp_nonce_url( add_query_arg( 'pms_psp_disabled_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>"),
                    'notice-warning');

            }

            add_filter( 'pre_update_option_pms_payments_settings', 'pms_remove_psp_restriction', 20, 2 );

            delete_transient( 'pms_dashboard_issues_cache' );

        }

        /**
         * Add a notice when the Stripe gateway was activated, future recurring payments exist but the Stripe account is now Disconnected
        */
        if( !pms_is_payment_test_mode() ){
            $stripe_account_was_connected = get_option( 'pms_stripe_connect_live_account_connected', false );
            $stripe_account = pms_stripe_connect_get_account();

            if( empty( $stripe_account ) && !empty( $stripe_account_was_connected ) && $stripe_account_was_connected == 'yes' ){
    
                // check if members with future payments exist before showing the notification
                $args = array(
                    'status'                     => 'active',
                    'billing_next_payment_after' => date( 'Y-m-d H:i:s' ),
                    'number'                     => 1
                );
        
                $subscriptions = pms_get_member_subscriptions( $args );
    
                if( !empty( $subscriptions ) ){
                    $message = '<p>' . sprintf( __( 'Your %s Stripe Account is disconnected%s. In order to restore payments functionality for this website, please go to the %sPaid Member Subscriptions -> Settings -> Payments -> Gateways%s page and %sConnect%s your account again.', 'paid-member-subscriptions' ), '<strong>', '</strong>', '<a href="'. admin_url( 'admin.php?page=pms-settings-page&tab=payments&nav_sub_tab=payments_gateways' ) .'">', '</a>', '<strong>', '</strong>' ) . '</p>';
    
                    if( isset( $_REQUEST['page'] ) && $_REQUEST['page'] === 'pms-settings-page' ) {
            
                        new PMS_Add_General_Notices( 'pms_stripe_connect_disconnected',
                            $message,
                            'notice-error');
            
                    } else {
            
                        new PMS_Add_General_Notices( 'pms_stripe_connect_disconnected',
                            sprintf( $message . __( ' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . wp_nonce_url( add_query_arg( 'pms_stripe_connect_disconnected_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>"),
                            'notice-error');
            
                    }
                }
    
            }
        }

        /**
         * Add a notice when the website currency is BGN
        */
        if( !pms_is_payment_test_mode() ){

            $currency = pms_get_active_currency();

            if( $currency === 'BGN' ){

                $message = '<p>' . sprintf( __( '%sOn January 1, 2026, Bulgaria will join the Eurozone and the Bulgarian Leva (BGN) will be deprecated in favor of the Euro (EUR).%s<br><br>In order for payments to work correctly after that date, %syou need to switch the current active currency to EUR%s by going to %sPaid Member Subscriptions -> Settings -> Payments -> Currency%s.<br>The price of your Subscription Plans should also be updated to reflect this transition by going to the %sPaid Member Subscriptions -> Subscription Plans%s page.<br><br>Your recurring payments in BGN will be automatically converted to EUR after %s29.12.2025%s at the official fixed currency exchange rate of %s1.95583 BGN = 1 EUR%s.', 'paid-member-subscriptions' ), '<strong>', '</strong>', '<strong>', '</strong>', '<a href="'. admin_url( 'admin.php?page=pms-settings-page&tab=payments&nav_sub_tab=payments_general' ) .'">', '</a>', '<a href="'. admin_url( 'edit.php?post_type=pms-subscription' ) .'">', '</a>', '<strong>', '</strong>', '<strong>', '</strong>', '<strong>', '</strong>', '<strong>', '</strong>' ) . '</p>';

                if( isset( $_REQUEST['page'] ) && $_REQUEST['page'] === 'pms-settings-page' ) {
        
                    new PMS_Add_General_Notices( 'pms_bgn_currency_migration_own_pages',
                        $message,
                        'notice-error');
        
                } else {
        
                    new PMS_Add_General_Notices( 'pms_bgn_currency_migration',
                        sprintf( $message . __( ' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . wp_nonce_url( add_query_arg( 'pms_stripe_connect_disconnected_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>"),
                        'notice-error');
        
                }

            }
            
        }


        /**
         * Adds a dismissable admin notice on all WordPress pages and a non-dismissable admin notice on PMS's
         * Settings page requiring SSL to be enabled in order for all functionality to be available
         *
         */
        if( ! pms_is_https() ) {

            $message = __( 'Your website doesn\'t seem to have SSL enabled. Some functionality will not work without a valid SSL certificate. Please enable SSL and ensure your server has a valid SSL certificate.', 'paid-member-subscriptions' );

            if( isset( $_REQUEST['page'] ) && $_REQUEST['page'] === 'pms-settings-page' ) {

                new PMS_Add_General_Notices( 'pms_force_website_https_on_pms_pages',
                    $message,
                    'notice-warning');

            } else {

                new PMS_Add_General_Notices( 'pms_force_website_https',
                    sprintf( $message . __( ' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . esc_url( wp_nonce_url( add_query_arg( 'pms_force_website_https_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>"),
                    'notice-warning');

            }

        }

        if( defined( 'PMS_PAID_PLUGIN_DIR' ) ){

            /**
             * Add a notice if the serial number is expired
             *
             */
            $pms_serial_number        = pms_get_serial_number();
            $pms_serial_number_status = pms_get_serial_number_status();
            $license_details          = pms_get_license_details();

            if( empty( $pms_serial_number ) || $pms_serial_number_status == 'missing' ) {

                if( !is_multisite() )
                    $register_url = 'admin.php?page=pms-settings-page&tab=general';
                else
                    $register_url = network_admin_url( 'admin.php?page=pms-register-page' );

                $message = __( 'Your <strong>Paid Member Subscriptions</strong> license is missing or invalid. <br/>Please %1$sregister Your Copy%2$s to receive access to premium addons, automatic updates and support. Need a license key? %3$sPurchase one now%4$s', 'paid-member-subscriptions' );

                if( in_array( 'stripe_connect', pms_get_active_payment_gateways() ) )
                    $message .= '<br>' . __( 'Without an active license you are also paying additional <strong>Stripe fees</strong>.', 'paid-member-subscriptions' );

                $message = sprintf( '<p>' . $message . '</p>', "<a href='". esc_url( $register_url ) ."'>", "</a>", "<a href='https://www.cozmoslabs.com/wordpress-paid-member-subscriptions/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-pro-no-active-license#pricing' target='_blank' class='button-primary'>", "</a>" );
                
                /* if we are on our own plugin pages make the expired license notification non dismissible */
                $pms_notifications_instance = PMS_Plugin_Notifications::get_instance();
                if( !$pms_notifications_instance->is_plugin_page() ) {//add the dismiss button only on other pages in admin
                    $message .= sprintf(__(' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . esc_url( wp_nonce_url( add_query_arg( 'pms_no_license_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>");
                    $pms_force_show = false;
                } else {
                    $pms_force_show = true;//sets the forceShow parameter of PMS_Add_General_Notices to true so we don't take into consideration the dismiss user meta
                }

                new PMS_Add_General_Notices( 'pms_no_license',
                    $message,
                    'error',
                    '',
                    '',
                    $pms_force_show
                );

            } else if( !empty( $pms_serial_number ) && $pms_serial_number_status == false ){

                if( !is_multisite() )
                    $register_url = 'admin.php?page=pms-settings-page&tab=general';
                else
                    $register_url = network_admin_url( 'admin.php?page=pms-register-page' );

                $message = __( 'Your <strong>Paid Member Subscriptions</strong> license is not activated. <br/>Please %1$sactivate%2$s your license in order to receive access to automatic updates and support. Need a license key? %3$sPurchase one now%4$s', 'paid-member-subscriptions' );

                if( in_array( 'stripe_connect', pms_get_active_payment_gateways() ) )
                    $message .= '<br>' . __( 'Without an active license you are also paying additional <strong>Stripe fees</strong>.', 'paid-member-subscriptions' );

                $message = sprintf( '<p>' . $message . '</p>', "<a href='". esc_url( $register_url ) ."'>", "</a>", "<a href='https://www.cozmoslabs.com/wordpress-paid-member-subscriptions/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-pro-license-not-activated#pricing' target='_blank' class='button-primary'>", "</a>" );

                /* if we are on our own plugin pages make the expired license notification non dismissible */
                $pms_notifications_instance = PMS_Plugin_Notifications::get_instance();
                if( !$pms_notifications_instance->is_plugin_page() ) {//add the dismiss button only on other pages in admin
                    $message .= sprintf(__(' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . esc_url( wp_nonce_url( add_query_arg( 'pms_license_not_activated_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>");
                    $pms_force_show = false;
                } else {
                    $pms_force_show = true;//sets the forceShow parameter of PMS_Add_General_Notices to true so we don't take into consideration the dismiss user meta
                }

                new PMS_Add_General_Notices( 'pms_license_not_activated',
                    $message,
                    'error',
                    '',
                    '',
                    $pms_force_show
                );

            } elseif ( $pms_serial_number_status == 'expired' ) {

                $pms_expired_message = __( 'Your <strong>Paid Member Subscriptions license has expired</strong>.', 'paid-member-subscriptions' ) . '<br><br>';

                $pms_expired_message .= sprintf( __( 'Please <a target="_blank" href="%s">Renew Your License</a> to continue receiving access to new features, premium addons, product downloads & automatic updates — including important security patches and WordPress compatibility.', 'paid-member-subscriptions' ), esc_url( 'https://www.cozmoslabs.com/account/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-expired-license' ) );

                if( in_array( 'stripe_connect', pms_get_active_payment_gateways() ) )
                    $pms_expired_message .= '<br>' . __( 'Without an active license you are also paying additional <strong>Stripe fees</strong>.', 'paid-member-subscriptions' );

                $pms_expired_message .= '<br><br><a class="button-primary" href="' . esc_url( 'https://www.cozmoslabs.com/account/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-expired-license' ) . '">Renew now</a>';

                /* if we are on our own plugin pages make the expired license notification non dismissible */
                $pms_notifications_instance = PMS_Plugin_Notifications::get_instance();
                if( !$pms_notifications_instance->is_plugin_page() ) {//add the dismiss button only on other pages in admin
                    $pms_expired_message .= sprintf(__(' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . esc_url( wp_nonce_url( add_query_arg( 'pms_expired_licence_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>");
                    $pms_force_show = false;
                } else {
                    $pms_force_show = true;//sets the forceShow parameter of PMS_Add_General_Notices to true so we don't take into consideration the dismiss user meta
                }

                new PMS_Add_General_Notices( 'pms_expired_licence',
                    $pms_expired_message,
                    'error',
                    '',
                    '',
                    $pms_force_show );

            } elseif( !empty( $license_details ) && !empty( $license_details->expires ) && $license_details->expires !== 'lifetime' ) {

                // Maybe add about to expire notice
                if( ( !isset( $license_details->subscription_status ) || $license_details->subscription_status != 'active' ) && strtotime( $license_details->expires ) < strtotime( '+14 days' ) ){
                    new PMS_Add_General_Notices( 'pms_about_to_expire_licence',
                        sprintf( __( 'Your <strong>Paid Member Subscriptions</strong> license is about to expire on <strong>%1$s</strong>.<br/>Please <a href="%2$s" target="_blank">Renew Your Licence</a> to maintain access to new features, premium addons, product downloads & automatic updates — including important security patches and WordPress compatibility. <a class="button-primary" href="%3$s">Renew now</a>', 'paid-member-subscriptions' ), date_i18n( get_option( 'date_format' ), strtotime( $license_details->expires ) ), esc_url( 'https://www.cozmoslabs.com/account/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-expire-soon' ), esc_url( 'https://www.cozmoslabs.com/account/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-expire-soon' ) ).
                        sprintf( __( ' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . esc_url( wp_nonce_url( add_query_arg( 'pms_about_to_expire_licence_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>"),
                        'notice-warning' );
                }

            }

            if( isset( $license_details->license ) && $license_details->license == 'invalid' ){

                if( isset( $license_details->error ) && $license_details->error == 'no_activations_left' ){

                    $pms_activations_limit_message = sprintf( __( 'Your <strong>%s</strong> license has reached its activation limit.<br> Upgrade now for unlimited activations and extra features like invoices, taxes, global content restriction, email reminders and more. <a class="button-primary" href="%s">Upgrade now</a>', 'paid-member-subscriptions' ), PAID_MEMBER_SUBSCRIPTIONS, esc_url( 'https://www.cozmoslabs.com/account/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-activation-limit' ) );

                    $pms_notifications_instance = PMS_Plugin_Notifications::get_instance();
                    if( !$pms_notifications_instance->is_plugin_page() ) {//add the dismiss button only on other pages in admin
                        $pms_activations_limit_message .= sprintf(__(' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . esc_url( wp_nonce_url( add_query_arg( 'pms_basic_activations_limit_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>");
                        $pms_force_show = false;
                    } else {
                        $pms_force_show = true;//sets the forceShow parameter of PMS_Add_General_Notices to true so we don't take into consideration the dismiss user meta
                    }

                    new PMS_Add_General_Notices( 'pms_basic_activations_limit',
                        $pms_activations_limit_message,
                        'error',
                        '',
                        '',
                        $pms_force_show );
                }

            }

        }

        /**
         * Black Friday
         * 
         * Showing this to:
         *   free users
         *   users that have expired or disabled licenses
         */
        if( pms_bf_show_promotion() ){

            $license_status = pms_get_serial_number_status();

            $pms_notifications_instance = PMS_Plugin_Notifications::get_instance();

            // Plugin pages
            if( $pms_notifications_instance->is_plugin_page() ){

                $notification_id = 'pms_bf_2026';

                $message = '<div class="pms-bf-notice-container"><img style="max-width: 60px;width: 60px;" src="' . PMS_PLUGIN_DIR_URL . 'assets/images/pms-logo.svg" />';

                if ( defined( 'PMS_PAID_PLUGIN_DIR' ) && $license_status == 'expired' ){
                    $message .= '<div><p style="font-size: 110%;margin-top:0px;margin-bottom:4px;padding:0px;">' . '<strong>Renew your Paid Member Subscriptions license this Black Friday!</strong>' . '</p>';
                    $message .= '<p style="font-size: 110%;margin-top:0px;margin-bottom: 0px;padding:0px;">Don\'t miss out on our <strong>best prices & only sale of the year</strong>. <br><a class="button-primary" style="margin-top:6px;" href="https://www.cozmoslabs.com/account/?utm_source=pms-settings&utm_medium=client-site&utm_campaign=pms-bf-2026-renewal" target="_blank">Get Deal</a></p></div>';
                } else {
                    $message .= '<div><p style="font-size: 110%;margin-top:0px;margin-bottom:4px;padding:0px;">' . '<strong>Get the best price for Paid Member Subscriptions PRO this Black Friday</strong>!' . '</p>';
                    $message .= '<p style="font-size: 110%;margin-top:0px;margin-bottom: 0px;padding:0px;">This is a <strong>limited-time offer</strong>, so don\'t miss out on our <strong>only sale of the year</strong>. <br><a class="button-primary" style="margin-top:6px;" href="https://www.cozmoslabs.com/black-friday/?utm_source=pms-settings&utm_medium=client-site&utm_campaign=pms-bf-2026" target="_blank">Get Deal</a></p></div>';
                }

                $message .= '</div><a href="' . esc_url( wp_nonce_url( add_query_arg( array( 'pms_dismiss_admin_notification' => $notification_id ) ), 'pms_plugin_notice_dismiss' ) ) . '" type="button" class="notice-dismiss"><span class="screen-reader-text">' . __( 'Dismiss this notice.', 'paid-member-subscriptions' ) . '</span></a>';

                pms_add_plugin_notification( $notification_id, $message, 'pms-notice notice notice-info' );

            } else {

                $show_notification = true;

                // Profile Builder prints the combined banner on these pages when its own promo is on.
                if( function_exists( 'wppb_bf_show_shared_promotion' ) && wppb_bf_show_shared_promotion() )
                    $show_notification = false;

                if( class_exists( 'WPPB_Plugin_Notifications' ) ){
                    $wppb_notifications_instance = WPPB_Plugin_Notifications::get_instance();

                    if( $wppb_notifications_instance->is_plugin_page() )
                        $show_notification = true;
                }

                if( $show_notification === true ){
                    $notification_id = 'pms_bf_2026';

                    $message = '<img style="float: left; margin: 4px 8px 0 0; max-width: 20px;" src="' . PMS_PLUGIN_DIR_URL . 'assets/images/pms-logo.svg" />';
                    
                    if ( defined( 'PMS_PAID_PLUGIN_DIR' ) && $license_status == 'expired' )
                        $message .= '<p style="margin:0;padding:2px 30px 2px 0;font-size: 110%;"><strong>Upgrade to Paid Member Subscriptions PRO this Black Friday!</strong> Don\'t miss our only sale of the year. <a href="https://www.cozmoslabs.com/account/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-bf-2026-renewal" target="_blank">Learn more</a></p>';
                    else
                        $message .= '<p style="margin:0;padding:2px 30px 2px 0;font-size: 110%;"><strong>Upgrade to Paid Member Subscriptions PRO this Black Friday!</strong> Don\'t miss our only sale of the year. <a href="https://www.cozmoslabs.com/black-friday/?utm_source=wp-dashboard&utm_medium=client-site&utm_campaign=pms-bf-2026" target="_blank">Learn more</a></p>';
                    
                    $message .= '<a href="' . esc_url( wp_nonce_url( add_query_arg( array( 'pms_dismiss_admin_notification' => $notification_id ) ), 'pms_plugin_notice_dismiss' ) ) . '" type="button" class="notice-dismiss"><span class="screen-reader-text">' . __( 'Dismiss this notice.', 'paid-member-subscriptions' ) . '</span></a>';
            
                    pms_add_plugin_notification( $notification_id, $message, 'pms-notice notice notice-info', false, array(), true );
                }

            }

        }

        /**
         * Adds a dismissable admin notice on all WordPress pages and a non-dismissable admin notice on PMS's
         * Notify users that old addon-on plugins will no longer be maintained
         *
         */
        //if it's triggered in the frontend we need this include
        if( !function_exists('is_plugin_active') )
            include_once( ABSPATH . 'wp-admin/includes/plugin.php' );

        $old_addon_list = array(
            'pms-add-on-bbpress/index.php',
            'pms-add-on-content-dripping/index.php',
            'pms-add-on-discount-codes/index.php',
            'pms-add-on-email-reminders/index.php',
            'pms-add-on-member-subscription-fixed-period/index.php',
            'pms-add-on-global-content-restriction/index.php',
            'pms-add-on-group-memberships/index.php',
            'pms-add-on-invoices/index.php',
            'pms-add-on-labels-edit/index.php',
            'pms-add-on-multiple-subscriptions-per-user/index.php',
            'pms-add-on-navigation-menu-filtering/index.php',
            'pms-add-on-pay-what-you-want/index.php',
            'pms-add-on-paypal-express-pro/index.php',
            'pms-add-on-paypal-standard-recurring-payments/index.php',
            'pms-add-on-stripe/index.php',
            'pms-add-on-tax/index.php',
        );

        foreach( $old_addon_list as $addon_slug ) {
            if (is_plugin_active($addon_slug)) {
                $url_info = 'https://www.cozmoslabs.com/docs/paid-member-subscriptions/basic-information-and-installation/upgrade-to-version-2-5-0-or-newer/';
                $url_account = 'https://cozmoslabs.com/account/';
                $message = sprintf( __( '<h3>Paid Member Subscriptions - Important Update</h3><p><strong>All individual Paid Member Subscriptions add-on plugins <a href="%1$s" target="_blank">have been discontinued</a> and are now included in the premium Basic, Pro and Unlimited versions of Paid Member Subscriptions.</strong><br> Please log into your <a href="%2$s" target="_blank">account page</a>, download the new premium version which bundles all add-ons and install it. All of your individual add-on settings will be ported over.<br><br><strong>This change is mandatory in order to continue to receive updates to the premium functionalities.</strong></p>', 'paid-member-subscriptions' ), esc_url($url_info), esc_url($url_account) );
                new PMS_Add_General_Notices( 'pms_add_ons_repackage',
                    sprintf( $message . __( ' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<p><a href='" . esc_url( wp_nonce_url( add_query_arg( 'pms_add_ons_repackage_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) ) . "'>", "</a></p>"),
                    'notice-warning');
                break;
            }
        }

    }

    add_filter( 'pms_add_ons_repackage_notification_message', 'pms_notices_remove_repackage_notice_wrapper', 20, 2 );
    function pms_notices_remove_repackage_notice_wrapper( $processed_message, $original_message ){

        return '<div id="pms_add_ons_repackage" class="notice pms_add_ons_repackage notice-warning">'.$original_message.'</div>';

    }

    /**
     * The general notice wraps every message in a paragraph. This banner already contains its own blocks.
     */
    add_filter( 'pms_bf_2026_notification_message', 'pms_bf_notification_markup', 20, 2 );
    function pms_bf_notification_markup( $processed_message, $original_message ){

        return '<div id="pms_bf_2026" class="notice pms-notice notice-info" style="position:relative">'.$original_message.'</div>';

    }

    /**
     * Add a notice if a recurring PayPal gateway is active but API credentials are missing.
     * Runs on init (after textdomain load) so WordPress 6.7+ does not trigger _load_textdomain_just_in_time notices.
     */
    add_action( 'init', 'pms_general_notice_plugins_loaded', 5 );
    function pms_general_notice_plugins_loaded() {

        //check if related gateways are active
        $are_active = array_intersect( array( 'paypal_standard', 'paypal_pro', 'paypal_express' ), pms_get_active_payment_gateways() );

        $settings = get_option( 'pms_payments_settings' );

        // don't show if Never Renew Automatically is selected
        if( isset( $settings['recurring'] ) && $settings['recurring'] == 3 )
            return;

        if ( function_exists( 'pms_get_paypal_api_credentials' ) && pms_get_paypal_api_credentials() === false && !empty( $are_active ) ) {

            $message = sprintf( __( 'Your <strong>PayPal API credentials</strong> are missing. In order to for recurring subscriptions to work correctly you will need to add your API credentials %1$s here %2$s. %3$sLearn More%4$s', 'paid-member-subscriptions' ), '<a href="' . admin_url( 'admin.php?page=pms-settings-page&tab=payments' ) .'">', '</a>', '<a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/payment-gateways/paypal-standard/#Recurring_Payments_credentials">', '</a>' );

            if( isset( $_REQUEST['page'] ) && $_REQUEST['page'] === 'pms-settings-page' ) {

                new PMS_Add_General_Notices( 'pms_paypal_api_credentials',
                '<p>' . $message . '</p>',
                'notice-warning');

            } else {

                new PMS_Add_General_Notices( 'pms_paypal_api_credentials',
                sprintf( '<p>' . $message . __( ' %1$sDismiss%2$s', 'paid-member-subscriptions'), "<a href='" . esc_url( wp_nonce_url( add_query_arg( 'pms_paypal_api_credentials_dismiss_notification', '0' ), 'pms_general_notice_dismiss' ) ) . "' type='button' class='notice-dismiss'><span class='screen-reader-text'>", "</span></a>" ) . '</p>',
                'notice-warning');

            }

        }
    }

    /**
     * Add a notice requesting a plugin review on wp.org
     *
     */
    new PMS_Review_Request();

    function pms_bf_show_promotion(){

        if( !pms_bf_promotion_is_active() )
            return false;

        // The license is network-wide, and a subsite may not run the paid plugin even when the network owns it
        if( is_multisite() && !is_main_site() )
            return false;

        if( !defined( 'PMS_PAID_PLUGIN_DIR' ) )
            return true;

        // Unlimited already includes everything the promotion sells
        if( PAID_MEMBER_SUBSCRIPTIONS === 'Paid Member Subscriptions Unlimited' )
            return false;

        $license_details = pms_get_license_details();

        if( !empty( $license_details ) ){

            if( isset( $license_details->error ) && in_array( $license_details->error, [ 'expired', 'disabled', 'revoked', 'missing', 'no_activations_left' ] ) )
                return true;

        }
    
        return false;

    }
    
    function pms_bf_promotion_is_active(){
        
        $black_friday = array(
            'start_date' => '11/23/2026 00:00',
            'end_date'   => '12/01/2026 09:59',
        );
    
        $current_date = time();
    
        if( $current_date > strtotime( $black_friday['start_date'] ) && $current_date < strtotime( $black_friday['end_date'] ) )
            return true;

        return apply_filters( 'pms_bf_promotion_is_active', false );
    
    }

/**
 * Get license-related issues for dashboard display
 * 
 * Reuses the same license checks from pms_admin_general_notices()
 * to determine if there are any license issues.
 * 
 * @return array Array of license issues with issue keys and data
 */
function pms_get_license_issues(){
    
    $issues = array();
    
    // If paid version is not installed but the Stripe payment gateway is active, add an info issue telling user about the additional fees
    if( !defined( 'PMS_PAID_PLUGIN_DIR' ) ) {
        
        if( in_array( 'stripe_connect', pms_get_active_payment_gateways() ) ) {
            $issues['stripe_additional_fees'] = true;
        }

        return $issues;

    }

    // If paid version is installed, check for license issues
    $pms_serial_number        = pms_get_serial_number();
    $pms_serial_number_status = pms_get_serial_number_status();
    $license_details          = pms_get_license_details();
    
    // Check if serial number is missing
    if( empty( $pms_serial_number ) || $pms_serial_number_status == 'missing' ) {
        $issues['license_missing'] = array(
            'has_stripe' => in_array( 'stripe_connect', pms_get_active_payment_gateways() )
        );
    }
    // Check if serial number is not activated
    elseif( !empty( $pms_serial_number ) && $pms_serial_number_status == false ) {
        $issues['license_not_activated'] = array(
            'has_stripe' => in_array( 'stripe_connect', pms_get_active_payment_gateways() )
        );
    }
    // Check if license is expired
    elseif( $pms_serial_number_status == 'expired' ) {
        $issues['license_expired'] = array(
            'has_stripe' => in_array( 'stripe_connect', pms_get_active_payment_gateways() )
        );
    }
    
    // Check if license is invalid (activation limit reached)
    if( isset( $license_details->license ) && $license_details->license == 'invalid' ) {
        if( isset( $license_details->error ) && $license_details->error == 'no_activations_left' ) {
            $issues['license_activations_limit'] = true;
        }
    }
    
    return $issues;
}

/**
 * Add license issues to dashboard issues filter
 * 
 * @param array $issues Existing dashboard issues
 * @return array Modified issues array with license issues added
 */
function pms_add_license_issues_to_dashboard( $issues ){
    $license_issues = pms_get_license_issues();
    
    if( !empty( $license_issues ) ) {
        $issues = array_merge( $issues, $license_issues );
    }
    
    return $issues;
}
add_filter( 'pms_dashboard_issues', 'pms_add_license_issues_to_dashboard' );

/**
 * Interpret license issues for dashboard display
 * 
 * @param array|null $interpreted_issue Current interpretation (null by default)
 * @param string     $issue_key         The unique key identifying the issue type
 * @param array      $issue_data        Raw issue data
 * @return array|null Formatted issue array or null if not a license issue
 */
function pms_interpret_license_issue( $interpreted_issue, $issue_key, $issue_data ){
    
    // Build register URL
    $register_url = is_multisite() 
        ? network_admin_url( 'admin.php?page=pms-register-page' )
        : admin_url( 'admin.php?page=pms-settings-page&tab=general' );
    
    switch( $issue_key ) {
        
        case 'license_missing':
            $description = __( 'Your Paid Member Subscriptions license is missing or invalid. Please register your copy to receive access to premium addons, automatic updates and support.', 'paid-member-subscriptions' );
            
            if( !empty( $issue_data['has_stripe'] ) ) {
                $description .= ' <strong>' . __( 'Without an active license you are also paying additional Stripe fees.', 'paid-member-subscriptions' ) . '</strong>';
            }
            
            return array(
                'severity'    => 'critical',
                'title'       => __( 'License Missing', 'paid-member-subscriptions' ),
                'description' => $description,
                'actions'     => array(
                    array(
                        'text'     => __( 'Register License', 'paid-member-subscriptions' ),
                        'url'      => $register_url,
                        'type'     => 'primary',
                        'target'   => '_self',
                        'behavior' => 'url',
                    )
                ),
            );
        
        case 'license_not_activated':
            $description = __( 'Your Paid Member Subscriptions license is not activated. Please activate your license to receive access to automatic updates and support.', 'paid-member-subscriptions' );
            
            if( !empty( $issue_data['has_stripe'] ) ) {
                $description .= ' <strong>' . __( 'Without an active license you are also paying additional Stripe fees.', 'paid-member-subscriptions' ) . '</strong>';
            }
            
            return array(
                'severity'    => 'critical',
                'title'       => __( 'License Not Activated', 'paid-member-subscriptions' ),
                'description' => $description,
                'actions'     => array(
                    array(
                        'text'     => __( 'Activate License', 'paid-member-subscriptions' ),
                        'url'      => $register_url,
                        'type'     => 'primary',
                        'target'   => '_self',
                        'behavior' => 'url',
                    )
                ),
            );
        
        case 'license_expired':
            $description = __( 'Your Paid Member Subscriptions license has expired. Please renew your license to continue receiving access to new features, premium addons, product downloads and automatic updates.', 'paid-member-subscriptions' );
            
            if( !empty( $issue_data['has_stripe'] ) ) {
                $description .= ' <strong>' . __( 'Without an active license you are also paying additional Stripe fees.', 'paid-member-subscriptions' ) . '</strong>';
            }
            
            return array(
                'severity'    => 'critical',
                'title'       => __( 'License Expired', 'paid-member-subscriptions' ),
                'description' => $description,
                'actions'     => array(
                    array(
                        'text'     => __( 'Renew License', 'paid-member-subscriptions' ),
                        'url'      => 'https://www.cozmoslabs.com/account/?utm_source=pms-dashboard&utm_medium=client-site&utm_campaign=pms-expired-license',
                        'type'     => 'primary',
                        'target'   => '_blank',
                        'behavior' => 'url',
                    )
                ),
            );
        
        case 'license_activations_limit':
            return array(
                'severity'    => 'warning',
                'title'       => __( 'License Activation Limit Reached', 'paid-member-subscriptions' ),
                'description' => __( 'Your license has reached its activation limit. Upgrade now for unlimited activations and extra features.', 'paid-member-subscriptions' ),
                'actions'     => array(
                    array(
                        'text'     => __( 'Upgrade License', 'paid-member-subscriptions' ),
                        'url'      => 'https://www.cozmoslabs.com/account/?utm_source=pms-dashboard&utm_medium=client-site&utm_campaign=pms-activation-limit',
                        'type'     => 'secondary',
                        'target'   => '_blank',
                        'behavior' => 'url',
                    )
                ),
            );

        case 'stripe_additional_fees':
            return array(
                'severity'    => 'info',
                'title'       => __( 'Stripe Additional Fees', 'paid-member-subscriptions' ),
                'description' => sprintf( __( 'You are using the Stripe payment gateway without an active license, paying an additional %s fee for each Stripe transaction. A paid license will remove this additional fee.', 'paid-member-subscriptions' ), '<strong>2%</strong>' ),
                'actions'     => array(
                    array(
                        'text'     => __( 'Buy License', 'paid-member-subscriptions' ),
                        'url'      => 'https://www.cozmoslabs.com/wordpress-paid-member-subscriptions/?utm_source=pms-dashboard&utm_medium=client-site&utm_campaign=pms-stripe-additional-fees#pricing',
                        'type'     => 'primary',
                        'target'   => '_self',
                        'behavior' => 'url',
                    )
                ),
            );
        
        default:
            return $interpreted_issue;
    }
}
add_filter( 'pms_interpret_dashboard_issue', 'pms_interpret_license_issue', 10, 3 );
