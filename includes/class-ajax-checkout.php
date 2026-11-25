<?php

// Exit if accessed directly
if( ! defined( 'ABSPATH' ) ) exit;

// Return if PMS is not active
if( ! defined( 'PMS_VERSION' ) ) return;

/**
 * This is used to process an AJAX Checkout
 */
Class PMS_AJAX_Checkout_Handler {

    /**
     * Class instance
     */
    private static $instance = null;

    /**
     * The gateway slugs that support this functionality
     */
    private $supported_gateways = [];

    public function __construct() {

        $this->supported_gateways = [
            'stripe_connect',
            'paypal_connect',
            'authorize_net',
        ];

        // only load if the active gateways include one of the supported gateways
        $payments_settings = get_option( 'pms_payments_settings', false );

        if( empty( $payments_settings ) || empty( $payments_settings['active_pay_gates'] ) )
            return;

        $enabled = false;

        foreach( $this->supported_gateways as $gateway ){
            if( in_array( $gateway, $payments_settings['active_pay_gates'] ) ){
                $enabled = true;
                break;
            }
        }

        if( $enabled === false )
            return;

        // Process AJAX checkout
        add_action( 'wp_ajax_pms_process_checkout', array( $this, 'process_ajax_checkout' ) );
        add_action( 'wp_ajax_nopriv_pms_process_checkout', array( $this, 'process_ajax_checkout' ) );

        // Process Payment - Only used for Stripe when further front-end processing is required
        add_action( 'wp_ajax_pms_process_payment', array( $this, 'process_payment' ) );
        add_action( 'wp_ajax_nopriv_pms_process_payment', array( $this, 'process_payment' ) );

        // Grab a fresh process payment nonce - Only used for Stripe when further front-end processing is required
        add_action( 'wp_ajax_pms_update_nonce', array( $this, 'refresh_nonce' ) );
        add_action( 'wp_ajax_nopriv_pms_update_nonce', array( $this, 'refresh_nonce' ) );

        // Set form location for AJAX requests
        add_filter( 'pms_request_form_location', array( $this, 'set_request_form_location_for_ajax' ), 20, 2 );

        /**
         * When the form is submitted through an AJAX request to the website it will trigger the
         * normal flow of the plugin: validation -> register user -> process checkout
         *
         * The checkout will error out since we don't have the required payment data and we just want it
         * to register the user, payment, subscription at this point, then it will reach this action
         *
         * We hook the action in order to return some data to the front-end js in order to complete the
         * processing of this payment
         */
        //add_action( 'pms_checkout_error_before_redirect', array( $this, 'handle_checkout_error_redirect' ), 20, 2 );

        // Add process checkout nonce to form
        add_filter( 'pms_get_output_payment_gateways', array( $this, 'add_process_checkout_nonce_to_form' ), 10, 2 );

        // When the WPPB form uses PMS we reorder the fields in the ajax request so that the Subscription Plans field is last
        // This need to happen because on the save hook of that field, PMS does the necessary processing to create the payment 
        // and subscription. A request which is then intercepted by the redirect failure action
        add_filter( 'wppb_change_form_fields', array( $this, 'wppb_reorder_fields_when_doing_ajax_requests' ), 20, 2 );

        // Validate checkout through AJAX
        // This is using the same `process_ajax_checkout` function as the `pms_process_checkout` action but we catch it later and return the errors before further processing occurs
        add_action( 'wp_ajax_pms_validate_checkout', array( $this, 'process_ajax_checkout' ) );
        add_action( 'wp_ajax_nopriv_pms_validate_checkout', array( $this, 'process_ajax_checkout' ) );

        //add_action( 'pms_register_form_extra', array( $this, 'validate_ajax_checkout' ), 99 );
        add_action( 'pms_wppb_email_confirmation_form_extra', array( $this, 'validate_ajax_checkout' ), 99 );
        add_action( 'pms_process_checkout_validations', array( $this, 'validate_ajax_checkout' ), 99 );

    }

    /**
     * Get the class instance
     */
    public static function get_instance() {

        if ( null === self::$instance )
            self::$instance = new self();

        return self::$instance;

    }

    public function process_ajax_checkout(){

        if( !check_ajax_referer( 'pms_process_checkout', 'pms_nonce' ) )
            die();

        // this is simply added so the AJAX request to the website triggers the regular
        // form processing of the plugin

        // Process WPPB form manually based on the request data
        if( isset( $_REQUEST['form_type'] ) && $_REQUEST['form_type'] == 'wppb' ){

            $only_validate = isset( $_REQUEST['action'] ) && $_REQUEST['action'] == 'pms_validate_checkout' ? true : false;

            $this->process_wppb_checkout( $only_validate );

        }

    }

    public function process_payment(){

        // We use the same nonce as the process request for this one
        if( !check_ajax_referer( 'pms_process_payment', 'pms_nonce' ) )
            die();

        $payment_gateway = !empty( $_POST['pay_gate'] ) ? sanitize_text_field( $_POST['pay_gate'] ) : '';

        if( empty( $payment_gateway ) )
            die();

        // Make sure the payment gateway is enabled
        $active_gateways = pms_get_active_payment_gateways();

        if( !in_array( $payment_gateway, $active_gateways ) )
            die();
        
        $intent_id = !empty( $_POST['payment_intent'] ) ? sanitize_text_field( $_POST['payment_intent'] ) : '';

        if( empty( $intent_id ) )
            die();

        $user_id         = !empty( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
        $subscription_id = !empty( $_POST['subscription_id'] ) ? absint( $_POST['subscription_id'] ) : 0;
        $payment_id      = !empty( $_POST['payment_id'] ) ? absint( $_POST['payment_id'] ) : 0;

        if( empty( $user_id ) || empty( $subscription_id ) )
            die();

        $subscription = pms_get_member_subscription( $subscription_id );

        if( empty( $subscription->id ) )
            die();

        // A gift for an existing member moves the subscription to the recipient when its payment completes, and the webhook
        // can do that before this request. The buyer still owns that payment and finishes its checkout.
        $gift_buyer_id = $this->get_given_gift_buyer_id( $subscription, $payment_id );
        $owner_id      = !empty( $gift_buyer_id ) ? $gift_buyer_id : $subscription->user_id;

        if( $owner_id != $user_id )
            die();

        if( is_user_logged_in() && get_current_user_id() != $owner_id )
            die();

        // If payment doesn't exist, this is a free trial payment and we need to use subscription meta to determine if a next action was required
        if( empty( $payment_id ) ){

            $next_action       = pms_get_member_subscription_meta( $subscription_id, 'pms_stripe_next_action', true );
            $payment_intent_id = pms_get_member_subscription_meta( $subscription_id, 'pms_stripe_next_action_intent_id', true );
            $next_action_token = pms_get_member_subscription_meta( $subscription_id, 'pms_stripe_next_action_token', true );

        } else {

            $payment = pms_get_payment( $payment_id );

            if( !isset( $payment->id ) || $payment->member_subscription_id != $subscription_id || $payment->user_id != $user_id )
                die();

            $next_action       = pms_get_payment_meta( $payment->id, 'pms_stripe_next_action', true );
            $payment_intent_id = pms_get_payment_meta( $payment->id, 'pms_stripe_next_action_intent_id', true );
            $next_action_token = pms_get_payment_meta( $payment->id, 'pms_stripe_next_action_token', true );

            // If a 100% discount code is used, the payment exists but the extra processing data is not saved on the payment, but it should exist on the subscription
            if( empty( $next_action ) )
                $next_action = pms_get_member_subscription_meta( $subscription_id, 'pms_stripe_next_action', true );

            if( empty( $payment_intent_id ) )
                $payment_intent_id = pms_get_member_subscription_meta( $subscription_id, 'pms_stripe_next_action_intent_id', true );

            if( empty( $next_action_token ) )
                $next_action_token = pms_get_member_subscription_meta( $subscription_id, 'pms_stripe_next_action_token', true );

        }

        // Only process payments that are in the next action state
        if( empty( $next_action ) || $next_action != 1 )
            die();

        // Verify that the saved payment intent id is the same as the one processed in this request
        if( empty( $payment_intent_id ) || $payment_intent_id != $intent_id )
            die();

        // Bind this request to the browser that started the SCA flow.
        // The token was minted server-side when the next-action state was stored and handed back
        // only in that response, so knowledge of the intent id alone is not enough to drive this
        // handler against another member's records. Guest checkout has no logged-in user here, so
        // this token, not the current user, is the authorization gate.
        $request_token = !empty( $_POST['pms_resume_token'] ) ? sanitize_text_field( wp_unslash( $_POST['pms_resume_token'] ) ) : '';

        if( empty( $next_action_token ) || empty( $request_token ) || !hash_equals( (string) $next_action_token, $request_token ) )
            die();

        // The gift is paid and already belongs to the recipient, so nothing is left to process. Only show the buyer the gift message.
        if( !empty( $gift_buyer_id ) ){
            echo json_encode( array(
                'success'      => true,
                'redirect_url' => self::get_success_redirect_url( 'gift_subscription', $payment_id ),
            ) );
            die();
        }

        // The stored SCA state is deleted by the gateway once the intent is confirmed resolved, not
        // here, so a request that never reaches a resolved intent leaves the member able to retry.

        // Guard against a double-submit resolving the same intent twice. The resume state is not
        // cleared until the gateway confirms success, so without this lock two near-simultaneous
        // requests would both pass the checks above and both run the full success path (duplicate
        // activation, duplicate hooks). The gateway ends the request on both success and failure, so
        // the lock is released by its own short expiry rather than a matching delete; a genuine retry
        // of the same intent after that window still works because the resume state is left in place.
        $resume_lock = 'pms_sca_resume_' . md5( $intent_id );

        if( get_transient( $resume_lock ) )
            die();

        set_transient( $resume_lock, 1, MINUTE_IN_SECONDS );

        // Initialize gateway
        $gateway = pms_get_payment_gateway( $payment_gateway );

        $gateway->process_payment( $payment_id, $subscription_id );
        die();

    }

    /**
     * Get the buyer of a gift for an existing member, when completing this gift payment already moved the subscription to that member
     *
     * @param  object   $subscription   PMS_Member_Subscription object
     * @param  int      $payment_id
     * @return int
     */
    private function get_given_gift_buyer_id( $subscription, $payment_id ){

        if( empty( $payment_id ) || pms_get_member_subscription_meta( $subscription->id, 'gift_payment_id', true ) != $payment_id )
            return 0;

        $payment = pms_get_payment( $payment_id );

        if( empty( $payment->id ) || $payment->status != 'completed' || pms_get_payment_meta( $payment->id, 'gift_activated_user_id', true ) != $subscription->user_id )
            return 0;

        return (int)$payment->user_id;

    }

    public function refresh_nonce(){

        echo json_encode( wp_create_nonce( 'pms_process_payment' ) );
        die();

    }

    public function set_request_form_location_for_ajax( $location, $request ){

        if( !wp_doing_ajax() )
            return $location;

        if( !isset( $request['form_type'] ) )
            return $location;

        if( in_array( $request['form_type'], array( 'pms', 'wppb', 'pms_register' ) ) && isset( $request['action'] ) && $request['action'] == 'pms_process_payment' && empty( $location ) )
            $location = 'register';

        // set form location for wppb register AJAX requests, including the validation that runs before the checkout
        if( $request['form_type'] == 'wppb' && isset( $request['action'] ) && in_array( $request['action'], array( 'pms_process_checkout', 'pms_validate_checkout' ) ) )
            $location = 'register';

        return $location;

    }

    /**
     * Handle Checkout Error redirect after an AJAX request was done in order to continue processing
     *
     * @param  object    $subscription   PMS_Member_Subscription object
     * @param  object    $payment        PMS_Payment object, can be empty
     * @return JSON
     */
    public function handle_checkout_error_redirect( $subscription, $payment ){

        if( !wp_doing_ajax() || !( $subscription instanceof PMS_Member_Subscription ) )
            return;

        // Only Stripe Connect is using the checkout error redirect hook to continue processing
        if( !isset( $_POST['pay_gate'] ) || $_POST['pay_gate'] != 'stripe_connect' )
            return;

        do_action( 'pms_process_checkout_handle_error_redirect', $subscription, $payment );

        $data = array(
            'success' => false,
        );

        echo json_encode( $data );
        die();

    }

    /**
     * Add process checkout nonce to form
     *
     * @param  string   $output
     * @param  array    $pms_settings
     * @return string
     */
    public function add_process_checkout_nonce_to_form( $output, $pms_settings ) {

        // process checkout nonce
        $output .= '<input type="hidden" id="pms-process-checkout-nonce" name="pms_process_checkout_nonce" value="'. esc_attr( wp_create_nonce( 'pms_process_checkout' ) ) .'"/>';

        return $output;

    }

    /**
     * This function verifies if we're trying to process a checkout validation request through AJAX 
     * and sends the processing back to front-end if there are no errors
     */
    public function validate_ajax_checkout(){

        if( !wp_doing_ajax() )
            return;

        if( !isset( $_REQUEST['pms_nonce'] ) || !wp_verify_nonce( sanitize_text_field( $_REQUEST['pms_nonce'] ), 'pms_process_checkout' ) )
            return;

        if( isset( $_REQUEST['action'] ) && $_REQUEST['action'] == 'pms_validate_checkout' ){

            // If the form is a WPPB form, we need to let the process continue to the WPPB handler
            if( isset( $_REQUEST['form_type'] ) && $_REQUEST['form_type'] == 'wppb' )
                return;

            // Return generated errors
            if ( count( pms_errors()->get_error_codes() ) > 0 ){
                PMS_Form_Handler::return_generated_errors_for_ajax();
            }

            do_action( 'pms_ajax_checkout_validated' );

            $data = array(
                'success' => true,
            );

            echo json_encode( $data );
            die();

        }

        return;

    }

    public function wppb_reorder_fields_when_doing_ajax_requests( $fields, $form_args ){

        if( isset( $form_args['pms_custom_ajax_request'] ) && $form_args['pms_custom_ajax_request'] == true ){

            if( !empty( $fields ) ){

                $plans = null;

                foreach( $fields as $key => $field ){

                    if( $field['field'] == 'Subscription Plans' ){
                        $plans[$key] = $field;
                        unset( $fields[$key] );
                    }

                }

                if( !empty( $plans ) )
                    $fields = array_merge( $fields, $plans );

            }

        }

        return $fields;

    }

    public function process_wppb_checkout( $only_validate = false ){

        if( defined( 'WPPB_PLUGIN_DIR' ) )
            include_once( WPPB_PLUGIN_DIR . '/front-end/class-formbuilder.php' );
        else
            return false;

        $form = pms_wppb_get_form( isset( $_REQUEST['form_name'] ) ? sanitize_text_field( $_REQUEST['form_name'] ) : '' );

        do_action( 'pms_before_processing_wppb_checkout', $form, $only_validate );

        $field_check_errors = $form->wppb_test_required_form_values( $_REQUEST );

        if( empty( $field_check_errors ) ){

            if( $only_validate == true ){

                do_action( 'pms_ajax_checkout_validated' );

                $data = array(
                    'success' => true,
                );

                echo json_encode( $data );
                die();

            } else {

                do_action( 'wppb_before_saving_form_values', $_REQUEST, $form->args );

                // Process is started here, it gets completed by the PMS handler that gets triggered when the Subscription Plans field is saved
                $form->wppb_save_form_values( $_REQUEST) ;

                do_action( 'wppb_after_saving_form_values', $_REQUEST, $form->args );

            }

        } else {

            $data = array(
                'success'     => false,
                'wppb_errors' => $field_check_errors,
            );

            $pms_errors = pms_errors();

            if ( ! empty( $pms_errors->errors ) ) {
                $pms_error_messages = array();

                foreach( $pms_errors->errors as $error_code => $messages ) {

                    if ( ! empty( $messages[0] ) ) {
                        $pms_error_messages[] = array( 
                            'target'  => $error_code, 
                            'message' => $messages[0] 
                        );
                    }
                }

                if ( ! empty( $pms_error_messages ) ) {
                    $data['pms_errors'] = $pms_error_messages;
                }
            }

            echo json_encode( $data );
            die();

        }

    }

    /**
     * Similar to PMS_Form_Handler::get_redirect_url(), but with a naked else at the end to cover all the
     * logged out form locations
     *
     * @param  string        $form_location
     * @return string        Success redirect URL
     */
    public static function get_success_redirect_url( $form_location, $payment_id = 0 ){

        // Logged in actions that happen on the Account page
        if( in_array( $form_location, array( 'change_subscription', 'upgrade_subscription', 'downgrade_subscription', 'renew_subscription', 'retry_payment' ) ) ){

            $account_page = pms_get_page( 'account', true );
            $redirect_url = !empty( $_POST['current_page'] ) ? esc_url_raw( $_POST['current_page'] ) : '';

            if( empty( $redirect_url ) )
                $redirect_url = $account_page;

            $redirect_url = remove_query_arg( array( 'pms-action', 'subscription_id', 'subscription_plan', 'pmstkn' ), $redirect_url );
            $redirect_url = add_query_arg(
                array(
                    'pmsscscd'                   => base64_encode( 'subscription_plans' ),
                    'pms_gateway_payment_action' => base64_encode( $form_location ),
                    'pms_gateway_payment_id'     => !empty( $payment_id ) ? base64_encode( $payment_id ) : '',
                    'subscription_plan_id'       => !empty( $_POST['subscription_plans'] ) ? base64_encode( sanitize_text_field( $_POST['subscription_plans'] ) ) : '',
                ),
            $redirect_url );

        // This uses the register success URL, but without the registration message
        } else if ( in_array( $form_location, array( 'new_subscription' ) ) ){

            $redirect_url = pms_get_register_success_url();

            if( empty( $redirect_url ) && !empty( $_POST['current_page'] ) )
                $redirect_url = esc_url_raw( $_POST['current_page'] );

            $redirect_url = remove_query_arg( array( 'pms-action', 'subscription_id', 'subscription_plan', 'pmstkn' ), $redirect_url );
            $redirect_url = add_query_arg(
                array(
                    'pmsscscd'                   => base64_encode( 'subscription_plans' ),
                    'pms_gateway_payment_action' => base64_encode( $form_location ),
                    'pms_gateway_payment_id'     => !empty( $payment_id ) ? base64_encode( $payment_id ) : '',
                    'subscription_plan_id'       => !empty( $_POST['subscription_plans'] ) ? base64_encode( sanitize_text_field( $_POST['subscription_plans'] ) ) : '',
                ),
            $redirect_url );

        // Register success page or current page URL
        } else {

            $redirect_url = pms_get_register_success_url();

            // Add a success message if we should stay on the same page
            if( isset( $_POST['current_page'] ) && ( empty( $redirect_url ) || $redirect_url == $_POST['current_page'] ) ){

                $redirect_url = esc_url_raw( $_POST['current_page'] );

                if( empty( $payment_id ) ){

                    $user_email = isset( $_POST['user_email'] ) ? sanitize_text_field( $_POST['user_email'] ) : ( isset( $_POST['email'] ) ? sanitize_text_field( $_POST['email'] ) : '' );
                    $user       = get_user_by( 'email', $user_email );

                } else {

                    $payment = pms_get_payment( $payment_id );
                    $user    = get_userdata( $payment->user_id );

                }

                // WPPB Form
                if( isset( $_REQUEST['form_type'] ) && $_REQUEST['form_type'] == 'wppb' ){

                    // On the WPPB Form also take into account Form and Custom Redirects
                    $form = pms_wppb_get_form( isset( $_REQUEST['form_name'] ) ? sanitize_text_field( $_REQUEST['form_name'] ) : '' );

                    if( ! current_user_can( 'manage_options' ) && $form->args['form_type'] != 'edit_profile' && isset( $_POST['custom_field_user_role'] ) ) {
                        $user_role = sanitize_text_field( $_POST['custom_field_user_role'] );
                    } elseif( ! current_user_can( 'manage_options' ) && $form->args['form_type'] != 'edit_profile' && isset( $form->args['role'] ) ) {
                        $user_role = $form->args['role'];
                    } else {
                        $user_role = get_option( 'default_role' );
                    }

                    $wppb_redirect_url = false;

                    if( $form->args['redirect_activated'] == '-' ) {
                        $wppb_redirect_url = wppb_get_redirect_url( $form->args['redirect_priority'], 'after_registration', $form->args['redirect_url'], $user, $user_role );
                    } elseif( $form->args['redirect_activated'] == 'Yes' ) {
                        $wppb_redirect_url = $form->args['redirect_url'];
                    }

                    if( empty( $wppb_redirect_url ) ){
                        $message = apply_filters( 'wppb_register_success_message', sprintf( __( 'The account %1s has been successfully created!', 'paid-member-subscriptions' ), $user->user_login ), $user->user_login );

                        if ( function_exists( 'wppb_get_admin_approval_option_value' ) && wppb_get_admin_approval_option_value() === 'yes' ) {

                            $wppb_general_settings = get_option( 'wppb_general_settings' );

                            if( empty( $wppb_general_settings['adminApprovalOnUserRole'] ) || ( !empty( $wppb_general_settings['adminApprovalOnUserRole'] ) && in_array( $user_role, $wppb_general_settings['adminApprovalOnUserRole'] ) ) )
                                $message = apply_filters( 'wppb_register_success_message', sprintf( __( 'Before you can access your account %1s, an administrator has to approve it. You will be notified via email.', 'paid-member-subscriptions' ), $user->user_login ), $user->user_login );
                        }

                        $redirect_url = add_query_arg( 'pms_wppb_custom_success_message', true, $redirect_url );
                    } else {
                        $redirect_url = $wppb_redirect_url;
                    }

                    // Automatic login
                    if( !empty( $redirect_url ) ){
                        if( !empty( $form->args['login_after_register'] ) && strtolower( $form->args['login_after_register'] ) == 'yes' ){
                            $redirect_url = pms_wppb_get_autologin_url( $redirect_url, $payment_id );
                        }
                    }

                    if( empty( $message ) )
                        $message = apply_filters( 'wppb_register_success_message', sprintf( __( 'The account %1s has been successfully created!', 'paid-member-subscriptions' ), $user->user_login ), $user->user_login );

                } else {
                    $message = apply_filters( 'pms_register_subscription_success_message', __( 'Congratulations, you have successfully created an account.', 'paid-member-subscriptions' ) );

                    if ( function_exists( 'wppb_get_admin_approval_option_value' ) && wppb_get_admin_approval_option_value() === 'yes' ) {

                        $wppb_general_settings = get_option( 'wppb_general_settings' );

                        if( !empty( $wppb_general_settings['adminApprovalOnUserRole'] ) ){
                            $user_has_admin_approval_role = false;

                            foreach ( $user->roles as $role ) {
                                if ( in_array( $role, $wppb_general_settings['adminApprovalOnUserRole'] ) ) {
                                    $user_has_admin_approval_role = true;
                                    break;
                                }
                            }

                            if( $user_has_admin_approval_role )
                                $message .= '<br><br>' . sprintf( __( 'Before you can access your account %1s, an administrator has to approve it. You will be notified via email.', 'paid-member-subscriptions' ), '<strong>' . $user->user_login . '</strong>' );
                        }

                    }
                }

                $redirect_url = add_query_arg( array( 'pmsscscd' => base64_encode( 'subscription_plans' ), 'pmsscsmsg' => pms_store_redirect_message( $message ) ), $redirect_url );

            // Redirecting to a new page
            } else {

                // Take into account autologin from the WPPB form
                if( isset( $_REQUEST['form_type'] ) && $_REQUEST['form_type'] == 'wppb' ){

                    $form = pms_wppb_get_form( isset( $_REQUEST['form_name'] ) ? sanitize_text_field( $_REQUEST['form_name'] ) : '' );

                    if( !empty( $form->args['redirect_url'] ) )
                        $redirect_url = $form->args['redirect_url'];

                    if( !empty( $form->args['login_after_register'] ) && strtolower( $form->args['login_after_register'] ) == 'yes' ){
                        $redirect_url = pms_wppb_get_autologin_url( $redirect_url, $payment_id );
                    }

                }

            }

            $redirect_url = add_query_arg(
                array(
                    'pmsscscd'                   => base64_encode( 'subscription_plans' ),
                    'pms_gateway_payment_action' => base64_encode( $form_location ),
                    'pms_gateway_payment_id'     => !empty( $payment_id ) ? base64_encode( $payment_id ) : '',
                    'subscription_plan_id'       => !empty( $_POST['subscription_plans'] ) ? base64_encode( sanitize_text_field( $_POST['subscription_plans'] ) ) : '',
                ),
            $redirect_url );

        }

        // Same filter as PMS_Form_Handler::process_checkout()
        return apply_filters( 'pms_get_redirect_url', $redirect_url, $form_location, $payment_id );

    }

    /**
     * Get the payment error redirect URL
     *  
     * @param  int    $payment_id The payment ID
     * @return string The redirect URL
     */
    public static function get_payment_error_redirect_url( $payment_id = 0 ){

        $account_page = pms_get_page( 'account', true );

        $pms_is_register = is_user_logged_in() ? 0 : 1;

        $redirect_url = !empty( $_POST['current_page'] ) ? esc_url_raw( $_POST['current_page'] ) : $account_page;

        // Take into account autologin from the WPPB form
        if( isset( $_REQUEST['form_type'] ) && $_REQUEST['form_type'] == 'wppb' ) {

            $form = pms_wppb_get_form( isset( $_REQUEST['form_name'] ) ? sanitize_text_field( $_REQUEST['form_name'] ) : '' );

            if( !empty( $form->args['login_after_register'] ) && strtolower( $form->args['login_after_register'] ) == 'yes' ) {
                $redirect_url = pms_wppb_get_autologin_url( $redirect_url, $payment_id );
            }

        }

        $redirect_url = apply_filters( 'pms_ajax_payment_error_redirect_url', $redirect_url, $payment_id, $pms_is_register );

        return add_query_arg( array( 'pms_payment_error' => '1', 'pms_is_register' => $pms_is_register, 'pms_payment_id' => $payment_id ), $redirect_url );

    }

    /**
     * Get the checkout data from the POST data
     * 
     * @return array The checkout data
     */
    public static function get_checkout_data(){

        $target_keys = array(
            'subscription_plans',
            'pms_default_recurring',
            'discount_code',
            'pms_billing_first_name',
            'pms_billing_last_name',
            'pms_billing_email',
            'pms_billing_company',
            'pms_billing_address',
            'pms_billing_city',
            'pms_billing_zip',
            'pms_billing_country',
            'pms_billing_state',
            'pms_vat_number',
            'form_type',
            'pms_current_subscription'
        );

        if( !empty( $_POST['subscription_plans'] ) )
            $target_keys[] = sprintf( 'subscription_price_%s', absint( $_POST['subscription_plans'] ) );

        $checkout_data = array();

        foreach( $_POST as $key => $value ){
            if( in_array( $key, $target_keys ) )
                $checkout_data[$key] = $value;
        }

        return apply_filters( 'pms_ajax_get_checkout_data', $checkout_data );

    }

}

// Initialize the class
PMS_AJAX_Checkout_Handler::get_instance();