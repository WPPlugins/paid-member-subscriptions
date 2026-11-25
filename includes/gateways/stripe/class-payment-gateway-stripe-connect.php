<?php

// Exit if accessed directly
if( ! defined( 'ABSPATH' ) ) exit;

// Return if PMS is not active
if( ! defined( 'PMS_VERSION' ) ) return;

use Stripe\Stripe;

Class PMS_Payment_Gateway_Stripe_Connect extends PMS_Payment_Gateway {

    /** The Stripe Token generated from the credit card information
     *
     * @access protected
     * @var string
     *
     */
    protected $stripe_token;

    /**
     * The Stripe API secret key
     *
     * @access protected
     * @var string
     *
     */
    protected $secret_key;

    /**
     * The discount code being used on checkout
     *
     * @access protected
     * @var string
     *
     */
    protected $discount = false;


    protected $stripe_client;

    /**
     * The features supported by the payment gateway
     *
     * @access public
     * @var array
     *
     */
    public $supports;

    /**
     * The Customer ID for the current checkout
     *
     * @access protected
     * @var string
     *
     */
    private $customer_id       = '';

    /**
     * Connected Stripe Account ID
     *
     * @access protected
     * @var string
     *
     */
    private $connected_account = false;

    public $gateway_slug = 'stripe_connect';

    /**
     * The class instance
     */
    private static $instance = null;

    /**
     * Initialisation
     *
     */
    public function __construct() {

        parent::__construct();

        $this->supports = array(
            'plugin_scheduled_payments',
            'recurring_payments',
            'subscription_sign_up_fee',
            'subscription_free_trial',
            'change_subscription_payment_method_admin',
            'update_payment_method',
            'billing_cycles',
            'refunds'
        );

        // don't add any hooks if the gateway is not active
        if( !in_array( $this->gateway_slug, pms_get_active_payment_gateways() ) )
            return;

        $this->set_appinfo();

        $environment = pms_is_payment_test_mode() ? 'test' : 'live';

        $this->connected_account = get_option( 'pms_stripe_connect_'. $environment .'_account_id', false );

        // Set API secret key
        $api_credentials  = pms_stripe_connect_get_api_credentials();
        $this->secret_key = ( !empty( $api_credentials['secret_key'] ) ? $api_credentials['secret_key'] : '' );

        if( empty( $this->secret_key ) )
            return;

        $this->stripe_client = new \Stripe\StripeClient( $this->secret_key );

        // Set Stripe token obtained with Stripe JS
        $this->stripe_token = ( !empty( $_POST['stripe_token'] ) ? sanitize_text_field( $_POST['stripe_token'] ) : '' );

        // Set discount
        if( !empty( $_POST['discount_code'] ) && function_exists( 'pms_in_get_discount_by_code' ) )
            $this->discount = pms_in_get_discount_by_code( sanitize_text_field( $_POST['discount_code'] ) );

        if( empty( $this->payment_id ) && isset( $_POST['payment_id'] ) )
            $this->payment_id = (int)$_POST['payment_id'];

        if( empty( $this->form_location ) && isset( $_POST['form_location'] ) )
            $this->form_location = sanitize_text_field( $_POST['form_location'] );

        if( !is_admin() ) {

            // Add the needed sections for the checkout forms
            add_filter( 'pms_extra_form_sections', array( __CLASS__, 'register_form_sections' ), 25, 2 );

            // Add the needed form fields for the checkout forms
            add_filter( 'pms_extra_form_fields',   array( __CLASS__, 'register_form_fields' ), 25, 2 );

            // In case of a failed payment, replace the default Profile Builder success message
            add_action( 'wppb_save_form_field',          array( $this, 'wppb_success_message_wrappers' ) );

            // Don't let users use the same card for multiple trials using the same subscription plan
            add_action( 'pms_checkout_has_trial', array( $this, 'disable_trial_if_duplicate_card' ) );

            // add Stripe publishable keys into the form
            add_filter( 'pms_get_output_payment_gateways', array( $this, 'field_publishable_key' ), 10, 2 );

            // Payment Intent AJAX nonce
            add_filter( 'pms_get_output_payment_gateways', array( $this, 'field_ajax_nonces' ), 10, 2 );

            // Add Publishable Key to Update Payment method form
            add_action( 'pms_update_payment_method_form_bottom', array( $this, 'update_payment_form_field_publishable_key' ) );

            // Add Update Payment Method ajax request nonce to form
            add_action( 'pms_update_payment_method_form_bottom', array( $this, 'field_update_payment_method_nonce' ), 20 );

            // Process Update Payment Method request
            add_action( 'pms_update_payment_method_stripe_connect', array( $this, 'update_customer_payment_method' ) );

            add_action( 'pms_update_payment_method_stripe_intents', array( $this, 'update_customer_payment_method' ) );

            // Add Form Fields placeholder
            add_action( 'pms_output_form_field_stripe_placeholder', array( $this, 'output_form_field_stripe_placeholder' ) );

        }

    }

    public static function get_instance() {

        if ( null === self::$instance )
            self::$instance = new self();

        return self::$instance;

    }

    /**
     * Validates that the gateway credentials are configured
     *
     */
    public function validate_credentials() {

        $api_credentials = pms_stripe_connect_get_api_credentials();

        if ( empty( $api_credentials['secret_key'] ) )
            pms_errors()->add( 'form_general', __( 'The selected gateway is not configured correctly: <strong>Stripe API Secret Key is missing</strong>. Contact the system administrator.', 'paid-member-subscriptions' ) );

    }

    public function reset_stripe_client(){

        $api_credentials  = pms_stripe_connect_get_api_credentials();
        $this->secret_key = ( !empty( $api_credentials['secret_key'] ) ? $api_credentials['secret_key'] : '' );

        if( !empty( $this->secret_key ) ){
            $this->stripe_client = new \Stripe\StripeClient( $this->secret_key );
        }

    }

    /**
     * Create the customer and save the customer's card id in Stripe and also save their ids as metadata
     * for the provided subscription as the payment method metadata needed for future payments
     *
     * @param int $subscription_id
     *
     * @return bool
     *
     */
    public function register_automatic_billing_info( $subscription_id = 0 ) {

        if( empty( $subscription_id ) )
            return false;

        $subscription = pms_get_member_subscription( $subscription_id );

        if( empty( $subscription->id ) )
            return false;

        $payment = pms_get_payment( $this->payment_id );

        // Set subscription plan
        if( empty( $this->subscription_plan ) ){

            if( !empty( $payment ) )
                $this->subscription_plan = pms_get_subscription_plan( $payment->subscription_id );
            else if( !empty( $_POST['subscription_plan_id'] ) )
                $this->subscription_plan = pms_get_subscription_plan( absint( $_POST['subscription_plan_id'] ) );

        }

        $is_trial_or_zero = empty( $payment->id ) || $payment->amount == 0 || ( !is_null( $this->sign_up_amount ) && $this->sign_up_amount == 0 );

        if( !empty( $_REQUEST['stripe_confirmation_token'] ) ){

            if( $is_trial_or_zero ){

                $intent = $this->create_setup_intent( sanitize_text_field( $_REQUEST['stripe_confirmation_token'] ), $subscription );

                if( isset( $intent->next_action ) && !is_null( $intent->next_action ) && !empty( $intent->next_action->type ) ){
    
                    // Save the next step as subscription meta for free trial payments
                    pms_update_member_subscription_meta( $subscription->id, 'pms_stripe_next_action', 1 );
                    pms_update_member_subscription_meta( $subscription->id, 'pms_stripe_next_action_intent_id', $intent->id );
                    pms_update_member_subscription_meta( $subscription->id, 'pms_stripe_next_action_time', time() );

                    // Mint a token that binds the eventual resume request to this browser
                    $resume_token = wp_hash( wp_generate_password( 32, false ) );
                    pms_update_member_subscription_meta( $subscription->id, 'pms_stripe_next_action_token', $resume_token );

                    $data = array(
                        'success'              => false,
                        'client_secret'        => $intent->client_secret,
                        'type'                 => $intent->next_action->type,
                        'redirect_url'         => isset( $intent->next_action->redirect_to_url->url ) ? $intent->next_action->redirect_to_url->url : '',
                        'payment_id'           => isset( $payment ) && isset( $payment->id ) ? $payment->id : 0,
                        'subscription_id'      => $subscription->id,
                        'user_id'              => $subscription->user_id,
                        'subscription_plan_id' => $subscription->subscription_plan_id,
                        'resume_token'         => $resume_token,
                    );
    
                    echo json_encode( $data );
                    die();
    
                }
                
                if( !empty( $intent->id ) ){

                    $payment_method = $this->get_reusable_payment_method( $intent );

                    // Save Customer and Card for this subscription
                    pms_update_member_subscription_meta( $subscription->id, '_stripe_customer_id', $intent->customer );
                    pms_update_member_subscription_meta( $subscription->id, '_stripe_card_id', $payment_method );
    
                    // Save Customer to usermeta
                    update_user_meta( $subscription->user_id, 'pms_stripe_customer_id', $intent->customer );

                    // In some cases, a payment exists so we can save the setup intent id to the payment
                    if( !empty( $payment ) ){
                        $payment->update( array(
                            'transaction_id' => $intent->id
                        ) );
                    }
                }
    
                if( !empty( $intent->status ) && in_array( $intent->status, array( 'succeeded', 'processing' ) ) ){

                    // Set `allow_redisplay` parameter to `always` on the payment method for logged out users. Logged in users have an option to save the payment method in their form.
                    if( !is_user_logged_in() ){
                        $this->stripe_client->paymentMethods->update( $intent->payment_method->id, [ 'allow_redisplay' => 'always' ] );
                    }

                    // If subscription had a trial, save card fingerprint
                    $this->save_trial_card( $subscription->id, $intent->payment_method );

                    // Save card expiration info
                    $this->save_payment_method_expiration_data( $subscription->id, $payment_method );

                    return true;


                } else {

                    return false;

                }

            }
        }

        if( $is_trial_or_zero )
            return false;

        return true;

    }

    public function process_payment( $payment_id = 0, $subscription_id = 0 ) {

        if( $payment_id != 0 )
            $this->payment_id = $payment_id;

        $payment = pms_get_payment( $this->payment_id );

        $target = isset( $_REQUEST['pmstkn_original'] ) ? 'pmstkn_original' : 'pmstkn';

        $form_location = PMS_Form_Handler::get_request_form_location( $target );

        if( isset( $_REQUEST['payment_intent'] ) && isset( $_REQUEST['pms_stripe_connect_return_url'] ) && $_REQUEST['pms_stripe_connect_return_url'] == 1 )
            $form_location = 'stripe_return_url';

        if( isset( $payment->status ) && $payment->status == 'completed' ){

            // If the payment is completed because the webhook was received already we don't want to touch it
            // But the payment can also be completed when a 100% discount code is used and in that scenario we need to continue
            if( empty( $_REQUEST['discount_code'] ) || ( !empty( $_REQUEST['discount_code'] ) && $payment->amount != 0 ) ){

                $intent = null;

                if( !empty( $_REQUEST['payment_intent'] ) && sanitize_text_field( $_REQUEST['payment_intent'] ) === $payment->transaction_id ){

                    try {
                        $intent = $this->stripe_client->paymentIntents->retrieve( $payment->transaction_id );
                    } catch( Exception $e ){
                        $intent = null;
                    }

                }

                // Back from an off-site payment page after the webhook completed the payment
                if( $form_location == 'stripe_return_url' ){

                    if( empty( $intent ) || !$this->return_url_client_secret_matches( $intent ) || empty( $intent->metadata->request_location ) )
                        return false;

                    $form_location = $intent->metadata->request_location;

                }

                // The payment is already completed (e.g. the webhook arrived first), so the resume
                // state is spent. Clear it here too, not only in the resume branch below.
                $this->delete_next_action_meta( $payment_id, $subscription_id );

                if( !empty( $intent ) )
                    $this->maybe_apply_payment_skipped_by_webhook( $payment, $subscription_id, $intent );

                $data = array(
                    'success'      => true,
                    'redirect_url' => PMS_AJAX_Checkout_Handler::get_success_redirect_url( $form_location, $payment->id ),
                );

                if( wp_doing_ajax() ){
                    echo json_encode( $data );
                    die();
                } else
                    return $data;
            }

        }

        $subscription = pms_get_member_subscription( $subscription_id );

        if( empty( $subscription->id ) )
            return false;

        if( !empty( $_REQUEST['stripe_confirmation_token'] ) ){

            // Create payment intent
            $payment_intent = $this->create_payment_intent( sanitize_text_field( $_REQUEST['stripe_confirmation_token'] ), $subscription );

            if( $payment_intent !== false && !empty( $payment_intent->id ) ){

                if( !empty( $payment ) ){
                    $payment->log_data( 'stripe_intent_created' );
    
                    // Save checkout data from $_POST to the payment 
                    // This is used for Webhooks if they need to update the subscription
                    $checkout_data = PMS_AJAX_Checkout_Handler::get_checkout_data();
                    $checkout_data['currency'] = !empty( $payment->currency ) ? $payment->currency : pms_get_active_currency();

                    // A webhook has no checkout request, so it cannot price the subscription again, e.g. in the currency the member picked
                    if( isset( $this->subscription_data['billing_amount'] ) )
                        $checkout_data['billing_amount'] = $this->subscription_data['billing_amount'];

                    pms_add_payment_meta( $payment->id, 'pms_checkout_data', $checkout_data );
                }

                // Maybe send request back to front-end for further actions
                if( isset( $payment_intent->next_action ) && !is_null( $payment_intent->next_action ) && !empty( $payment_intent->next_action->type ) ){

                    if( !empty( $payment->id ) ){   
                        if( $payment_intent->next_action->type == 'redirect_to_url' ){
                            $payment->log_data( 'stripe_intent_redirecting_offsite' );
                        }

                        $payment->update( array(
                            'transaction_id' => $payment_intent->id
                        ) );
                    }

                    // Save the next step to the payment as well
                    pms_update_payment_meta( $payment->id, 'pms_stripe_next_action', 1 );
                    pms_update_payment_meta( $payment->id, 'pms_stripe_next_action_intent_id', $payment_intent->id );
                    pms_update_payment_meta( $payment->id, 'pms_stripe_next_action_time', time() );

                    // Mint a token that binds the eventual resume request to this browser
                    $resume_token = wp_hash( wp_generate_password( 32, false ) );
                    pms_update_payment_meta( $payment->id, 'pms_stripe_next_action_token', $resume_token );

                    $data = array(
                        'success'              => false,
                        'client_secret'        => $payment_intent->client_secret,
                        'type'                 => $payment_intent->next_action->type,
                        'redirect_url'         => isset( $payment_intent->next_action->redirect_to_url->url ) ? $payment_intent->next_action->redirect_to_url->url : '',
                        'payment_id'           => $payment->id,
                        'subscription_id'      => $subscription->id,
                        'user_id'              => $subscription->user_id,
                        'subscription_plan_id' => $subscription->subscription_plan_id,
                        'resume_token'         => $resume_token,
                    );

                    echo json_encode( $data );
                    die();

                }

                $payment_method = $this->get_reusable_payment_method( $payment_intent );

                // A gift subscription goes to the recipient, so neither it nor its owner keeps the buyer's customer and payment method
                $is_gift = $form_location == 'gift_subscription';

                if( !$is_gift ){

                    // Save Customer and Card for this subscription
                    pms_update_member_subscription_meta( $subscription->id, '_stripe_customer_id', $payment_intent->customer );
                    pms_update_member_subscription_meta( $subscription->id, '_stripe_card_id', $payment_method );

                    // Save Customer to usermeta
                    update_user_meta( $subscription->user_id, 'pms_stripe_customer_id', $payment_intent->customer );

                }

                if( !empty( $payment_intent->status ) && in_array( $payment_intent->status, array( 'succeeded', 'processing' ) ) ){

                    // Complete Payment
                    if( $payment_intent->status == 'succeeded' ){

                        $payment->log_data( 'stripe_intent_confirmed' );

                        $payment->update( array( 
                            'status'         => 'completed',
                            'transaction_id' => $payment_intent->id
                        ) );

                    } else if ( $payment_intent->status == 'processing' ){

                        $payment->log_data( 'stripe_intent_processing' );

                        $payment->update( array( 
                            'transaction_id' => $payment_intent->id
                        ) );

                    }

                    // Set `allow_redisplay` parameter to `always` on the payment method for logged out users. Logged in users have an option to save the payment method in their form.
                    if( !is_user_logged_in() && !empty( $payment_intent->payment_method ) && !empty( $payment_intent->payment_method->id ) && isset( $payment_intent->setup_future_usage ) && in_array( $payment_intent->setup_future_usage, array( 'off_session', 'on_session' ) ) ){
                        $this->stripe_client->paymentMethods->update( $payment_intent->payment_method->id, [ 'allow_redisplay' => 'always' ] );
                    }

                    // If subscription had a trial, save card fingerprint
                    $this->save_trial_card( $subscription->id, $payment_intent->payment_method );

                    // Save card expiration info
                    if( !$is_gift )
                        $this->save_payment_method_expiration_data( $subscription->id, $payment_method );

                    do_action( 'pms_checkout_after_payment_is_processed', true, $subscription, $form_location );

                    // The form handler writes the subscription after this returns, and applies this filter last before its write.
                    // Claiming there means a request that dies first, even on a fatal error, leaves the checkout to the webhook.
                    add_filter( 'pms_checkout_subscription_data_before_update', function( $subscription_data ) use ( $subscription, $payment_intent, $payment, $form_location ){

                        if( !$this->claim_intent( $subscription->id, $payment_intent->id ) )
                            die( json_encode( array( 'success' => true, 'redirect_url' => PMS_AJAX_Checkout_Handler::get_success_redirect_url( $form_location, $payment->id ) ) ) );

                        return $subscription_data;

                    }, PHP_INT_MAX );

                    return true;


                } else {

                    error_log( '[STRIPE] Error or Unexpected Payment Intent Status. Payment Intent: ' . json_encode( $payment_intent ) );

                    $intent_error = $this->parse_intent_last_error( $payment_intent );

                    $error_code = !empty( $intent_error['data']['decline_code'] ) ? $intent_error['data']['decline_code'] : ( !empty( $intent_error['data']['code'] ) ? $intent_error['data']['code'] : 'card_declined' );

                    $payment->log_data( 'payment_failed', $intent_error, $error_code );
                    $payment->update( array( 'status' => 'failed' ) );

                    return false;

                }

            } else {

                return false;

            }
            
        } else if( !empty( $_REQUEST['payment_intent'] ) ){

            $intent_id = sanitize_text_field( $_REQUEST['payment_intent'] );

            // The intent ID comes from the request, so it can belong to a different checkout
            if( !$this->can_resume_intent( $intent_id, $payment, $subscription_id ) )
                return false;

            // The ID says which kind of intent it is, the request's setup_intent flag only reflects what the form expected
            try {

                if( strpos( $intent_id, 'seti_' ) === 0 )
                    $intent = $this->stripe_client->setupIntents->retrieve( $intent_id );
                else
                    $intent = $this->stripe_client->paymentIntents->retrieve( $intent_id );

            } catch( Exception $e ){

                error_log( '[STRIPE] Error retrieving intent ' . $intent_id . ': ' . $e->getMessage() );
                return false;

            }

            if( $form_location == 'stripe_return_url' ){

                if( !$this->return_url_client_secret_matches( $intent ) )
                    return false;

                if( !empty( $payment->id ) )
                    $payment->log_data( 'stripe_intent_returned_after_redirect' );

            }

            if( !$this->intent_matches_payment( $intent, $payment, $subscription_id ) ){

                if( !empty( $payment->id ) )
                    $payment->log_data( 'stripe_intent_mismatch', array( 'payment_intent_id' => $intent->id ) );

                return false;

            }

            if( !empty( $intent->metadata->request_location ) )
                $form_location = $intent->metadata->request_location;

            $payment_method = $this->get_reusable_payment_method( $intent );

            // A gift subscription goes to the recipient, so neither it nor its owner keeps the buyer's customer and payment method
            $is_gift = $form_location == 'gift_subscription';

            // Set PaymentMethod
            if( !empty( $intent->customer ) ){

                if( !$is_gift ){

                    // Save Customer and Card for this subscription
                    pms_update_member_subscription_meta( $subscription_id, '_stripe_customer_id', $intent->customer );
                    pms_update_member_subscription_meta( $subscription_id, '_stripe_card_id', $payment_method );

                    // Save Customer to usermeta
                    update_user_meta( $subscription->user_id, 'pms_stripe_customer_id', $intent->customer );

                }

                $this->update_customer_information( $intent->customer );

            }

            if( !empty( $intent->status ) && in_array( $intent->status, array( 'succeeded', 'processing' ) ) ){

                $is_recurring = $this->intent_metadata_flag( $intent, 'is_recurring' );
                $has_trial    = $this->intent_metadata_flag( $intent, 'has_trial' );

                $checkout_data = array();

                // Complete Payment
                if( !empty( $payment->id ) ){

                    if( $intent->status == 'succeeded' ){

                        $payment->log_data( 'stripe_intent_confirmed' );
                        $payment->update( array( 'status' => 'completed', 'transaction_id' => $intent->id ) );
    
                    } else if ( $intent->status == 'processing' ){
    
                        $payment->log_data( 'stripe_intent_processing' );
                        $payment->update( array( 'transaction_id' => $intent->id ) );
    
                    }

                    // After an off-site redirect $_POST is empty, so the plan and checkout fields come from the data saved with the intent
                    $saved_checkout_data = pms_get_payment_meta( $payment->id, 'pms_checkout_data', true );

                    if( is_array( $saved_checkout_data ) )
                        $checkout_data = $saved_checkout_data;

                    $checkout_data['subscription_plans'] = $payment->subscription_id;
                    $checkout_data['checkout_amount']    = $payment->amount;

                } else if( !empty( $intent->metadata->subscription_plan_id ) ){

                    // A free trial has no payment, so the plan is the one the SetupIntent was created for, not the one in the request
                    $checkout_data['subscription_plans'] = absint( $intent->metadata->subscription_plan_id );

                }

                // Set `allow_redisplay` parameter to `always` on the payment method for logged out users. Logged in users have an option to save the payment method in their form.
                if( !is_user_logged_in() && !empty( $intent->payment_method ) && !empty( $intent->payment_method->id ) ){
                    $this->stripe_client->paymentMethods->update( $intent->payment_method->id, [ 'allow_redisplay' => 'always' ] );
                }

                $this->update_subscription( $subscription, $form_location, $has_trial, $is_recurring, $checkout_data, $intent->id );

                // If subscription had a trial, save card fingerprint
                $this->save_trial_card( $subscription_id, $intent->payment_method );

                // Save card expiration info
                if( !$is_gift )
                    $this->save_payment_method_expiration_data( $subscription_id, $payment_method );

                do_action( 'pms_stripe_checkout_processed', $intent->object, $subscription_id, $payment->id, $form_location );

                do_action( 'pms_checkout_after_payment_is_processed', true, $subscription, $form_location );

                // The intent is resolved, so the resume state has served its purpose. Clearing it
                // here rather than in the AJAX handler means a request that never reaches a resolved
                // intent leaves the state intact for a genuine retry.
                $this->delete_next_action_meta( $payment_id, $subscription_id );

                $data = array(
                    'success'      => true,
                    'redirect_url' => PMS_AJAX_Checkout_Handler::get_success_redirect_url( $form_location, $payment->id ),
                );

                if( wp_doing_ajax() ){
                    echo json_encode( $data );
                    die();
                } else {
                    return $data;
                }

            } else {

                $intent_error = $this->parse_intent_last_error( $intent );

                if( empty( $intent_error ) && $intent->status != 'canceled' )
                    return false;

                $error_code = !empty( $intent_error['data']['decline_code'] ) ? $intent_error['data']['decline_code'] : ( !empty( $intent_error['data']['code'] ) ? $intent_error['data']['code'] : 'card_declined' );

                $payment->log_data( 'payment_failed', $intent_error, $error_code );
                $payment->update( array( 'status' => 'failed' ) );

                $data = array(
                    'success'      => false,
                    'redirect_url' => PMS_AJAX_Checkout_Handler::get_payment_error_redirect_url( $payment->id ),
                );

                if( wp_doing_ajax() ){
                    echo json_encode( $data );
                    die();
                } else {
                    return $data;
                }

            }

        }

        // Get the customer and card id from the database
        if( ! empty( $subscription_id ) ) {
            $this->customer_id  = pms_get_member_subscription_meta( $subscription_id, '_stripe_customer_id', true );
            $this->stripe_token = pms_get_member_subscription_meta( $subscription_id, '_stripe_card_id', true );
            $this->stripe_token = $this->replace_single_use_payment_method( $subscription_id, $this->stripe_token );
        }

        if( empty( $this->stripe_token ) )
            return false;

        //if form location is empty, the request is from plugin scheduled payments
        if ( empty( $form_location ) )
            $form_location = 'psp';

        if( empty( $this->subscription_plan ) )
            $this->subscription_plan = pms_get_subscription_plan( $subscription->subscription_plan_id );

        if( !empty( $payment->amount ) ) {

            // create payment intent
            try {
                // The raw home option keeps a subdirectory path and port and carries no TranslatePress language; webhook_is_for_this_site() accepts it.
                $metadata = apply_filters( 'pms_stripe_transaction_metadata', array(
                    'payment_id'           => $this->payment_id,
                    'request_location'     => $form_location,
                    'subscription_id'      => $subscription_id,
                    'subscription_plan_id' => $this->subscription_plan->id,
                    'home_url'             => get_option( 'home' ),
                    'is_recurring'         => $subscription->is_auto_renewing() ? 'true' : 'false',
                ), $payment, $form_location );

                $args = apply_filters( 'pms_stripe_process_payment_args', array(
                    'payment_method'      => $this->stripe_token,
                    'customer'            => $this->customer_id,
                    'amount'              => $payment->amount,
                    'currency'            => !empty( $payment->currency ) ? $payment->currency : $this->currency,
                    'confirmation_method' => 'manual',
                    'confirm'             => true,
                    'description'         => $this->subscription_plan->name,
                    'off_session'         => true,
                    'metadata'            => $metadata,
                ));

                $args['amount'] = $this->process_amount( $args['amount'], $args['currency'] );

                $args = self::add_application_fee( $args );

                $request_options = array();

                if( $form_location == 'psp' && !empty( $subscription->billing_next_payment ) ){

                    $request_options['idempotency_key'] = sprintf( 'pms-renewal-%s-%s-%s-sub%d-due%s-retry%d',
                        md5( $this->get_home_without_scheme() ),
                        $this->customer_id,
                        $this->stripe_token,
                        $subscription->id,
                        preg_replace( '/\D/', '', $subscription->billing_next_payment ),
                        pms_get_subscription_payments_retry_count( $subscription->id )
                    );

                }

                $intent = $this->stripe_client->paymentIntents->create( $args, $request_options );

                $payment->log_data( 'stripe_intent_created' );

                //add transaction ID to payment
                $payment->update( array( 'transaction_id' => $intent->id ) );

                if( !empty( $intent->status ) && in_array( $intent->status, array( 'succeeded', 'processing' ) ) ){

                    // Complete Payment
                    if( $intent->status == 'succeeded' ){

                        $payment->log_data( 'stripe_intent_confirmed' );
                        $payment->update( array( 'status' => 'completed' ) );

                    } else if ( $intent->status == 'processing' ){

                        $payment->log_data( 'stripe_intent_processing' );

                    }

                    // If subscription had a trial, save card fingerprint
                    $this->save_trial_card( $subscription_id, $this->stripe_token );

                    // If subscription was started using Stripe Intents or Stripe gateways, update this to connect
                    if( $subscription->payment_gateway != $this->gateway_slug ){

                        $update_data = array(
                            'payment_gateway' => $this->gateway_slug,
                        );

                        $payment->update( $update_data );
                        $subscription->update( $update_data );

                    }

                    return true;

                }

            } catch( Exception $e ) {

                $earlier_intent_id = $e instanceof \Stripe\Exception\IdempotencyException ? $this->adopt_earlier_renewal_charge( $subscription ) : false;

                if( !empty( $earlier_intent_id ) ){

                    $payment->log_data( 'stripe_renewal_already_charged', array( 'payment_intent_id' => $earlier_intent_id ) );

                    $this->fail_superseded_renewal_payment_silently( $payment );

                    return true;

                }

                $this->log_error_data( $e );

                $payment->update( array( 'status' => 'failed' ) );

                return false;

            }
        }

        return false;
    }

    /**
     * Find the earlier renewal attempt that charged the subscription's current billing date and save that charge on the attempt's own payment
     *
     * @param PMS_Member_Subscription $subscription
     *
     * @return string|false The Payment Intent ID, or false when no earlier attempt charged
     */
    private function adopt_earlier_renewal_charge( $subscription ){

        try {

            $intents = $this->stripe_client->paymentIntents->all( array(
                'customer' => $this->customer_id,
                'created'  => array( 'gte' => strtotime( $subscription->billing_next_payment ) - HOUR_IN_SECONDS ), // margin for clock drift between this server and Stripe
                'limit'    => 100,
            ) );

        } catch( Exception $e ) {

            return false;

        }

        foreach( $intents->data as $intent ){

            $metadata = $intent->metadata;

            if( !in_array( $intent->status, array( 'succeeded', 'processing' ) ) || empty( $metadata['payment_id'] ) || empty( $metadata['subscription_id'] ) || $metadata['subscription_id'] != $subscription->id || empty( $metadata['home_url'] ) || !$this->webhook_is_for_this_site( $metadata['home_url'] ) )
                continue;

            $earlier_payment = pms_get_payment( (int)$metadata['payment_id'] );

            if( empty( $earlier_payment->id ) || $earlier_payment->member_subscription_id != $subscription->id )
                continue;

            if( empty( $earlier_payment->transaction_id ) )
                $earlier_payment->update( array( 'transaction_id' => $intent->id ) );

            if( $intent->status == 'succeeded' && $earlier_payment->status != 'completed' ){

                $earlier_payment->log_data( 'stripe_intent_confirmed' );
                $earlier_payment->update( array( 'status' => 'completed' ) );

            }

            return $intent->id;

        }

        return false;

    }

    private function fail_superseded_renewal_payment_silently( $payment ){

        global $wpdb;

        $wpdb->update( $wpdb->prefix . 'pms_payments', array( 'status' => 'failed' ), array( 'id' => $payment->id ) );

    }

    /**
     * Process the payment refund
     *
     * @param $payment_id - the ID of the payment
     * @param $amount     - the amount to be refunded
     * @param $reason     - refund reason
     *
     * @return array
     */
    public function process_refund( $payment_id = 0, $amount = 0, $reason = '' ) {

        if( empty( $this->secret_key ) ) {
            return array( 'error' => esc_html__( 'Stripe API key not configured.', 'paid-member-subscriptions' ) );
        }

        if( empty( $payment_id ) || empty( $amount ) ) {
            return array( 'error' => esc_html__( 'Invalid payment ID or amount.', 'paid-member-subscriptions' ) );
        }

        // Get payment
        $payment = pms_get_payment( $payment_id );

        if( !$payment || !$payment->is_valid() ) {
            return array( 'error' => esc_html__( 'Payment not found.', 'paid-member-subscriptions' ) );
        }

        if( empty( $payment->transaction_id ) ) {
            return array( 'error' => esc_html__( 'No transaction ID found for this payment.', 'paid-member-subscriptions' ) );
        }

        try {

            // Add connected account if available
            $stripe_options = array();
            if( !empty( $this->connected_account ) ) {
                $stripe_options['stripe_account'] = $this->connected_account;
            }

            // Convert amount to cents for Stripe
            $payment_currency = pms_get_payment_currency( $payment );
            $refund_amount = $this->process_amount( $amount, $payment_currency );

            $refund_data = array(
                'payment_intent' => $payment->transaction_id,
                'amount'         => $refund_amount,
            );

            // Get the user who initiated the refund
            $user = wp_get_current_user();

            // Add reason if provided
            if( !empty( $reason ) ) {
                $refund_data['reason'] = 'requested_by_customer';
                $refund_data['metadata'] = array(
                    'reason'      => $reason,
                    'refunded_by' => $user->user_email
                );
            }

            // Create refund via Stripe client
            $refund = $this->stripe_client->refunds->create( $refund_data, $stripe_options );

            if( $refund && $refund->status === 'succeeded' ) {

                return array(
                    'success'         => true,
                    'message'         => esc_html__( 'Payment refunded successfully!', 'paid-member-subscriptions' ),
                    'payment_id'      => $payment_id,
                    'payment_gateway' => $payment->payment_gateway,
                    'transaction_id'  => $refund->id,
                    'user_id'         => $payment->user_id,
                    'amount'          => $amount,
                    'currency'        => $payment_currency,
                    'refunded_by'     => $user->ID,
                    'reason'          => $reason,
                );

            } else {
                return array( 'error' => esc_html__( 'Refund was not successful!', 'paid-member-subscriptions' ) );
            }

        } catch( \Stripe\Exception\InvalidRequestException $e ) {

            $stripe_error = $e->getMessage();

            // Handle refund process errors
            if( strpos( $stripe_error, 'already been refunded' ) !== false ) {

                $error_message = __( '<strong>Stripe:</strong> This payment has already been refunded.', 'paid-member-subscriptions' );

            } elseif( strpos( $stripe_error, 'No such charge' ) !== false ) {

                $error_message = __( '<strong>Stripe:</strong> The payment transaction was not found.', 'paid-member-subscriptions' );

            } elseif( strpos( $stripe_error, 'No such payment_intent' ) !== false ) {

                $error_message = __( '<strong>Stripe:</strong> The payment intent was not found.', 'paid-member-subscriptions' );

            } else {

                $error_message = sprintf( __( '<strong>Stripe:</strong> %s', 'paid-member-subscriptions' ), $stripe_error );

            }

            return array( 'error' => wp_kses_post( $error_message ) );

        } catch( Exception $e ) {

            $this->log_error_data( $e );

            return array( 'error' => wp_kses_post( sprintf( __( '<strong>Stripe:</strong> %s', 'paid-member-subscriptions' ), $e->getMessage() ) ) );

        }
    }

    // Fixes amount issue for zero decimal currencies
    public function process_amount( $amount, $currency = '' ) {

        $zero_decimal_currencies = $this->get_zero_decimal_currencies();

        if( empty( $currency ) )
            $currency = $this->currency;

        if ( !in_array( $currency, $zero_decimal_currencies ) )
            $amount = $amount * 100;

        return round( $amount );

    }

    public function get_zero_decimal_currencies(){
        return array(
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'
        );
    }

    protected function payment_response( $intent ) {

        if ( $intent->status == 'requires_action' && $intent->next_action->type == 'use_stripe_sdk' ) {

            echo json_encode(array(
                'requires_action'              => true,
                'payment_intent_client_secret' => $intent->client_secret,
                'payment_id'                   => $this->payment_id,
                'form_location'                => PMS_Form_Handler::get_request_form_location()
            ));

        } else if ( $intent->status == 'succeeded' ) {

            echo json_encode(array(
                'success'      => true,
                'redirect_url' => PMS_AJAX_Checkout_Handler::get_success_redirect_url( PMS_Form_Handler::get_request_form_location(), $this->payment_id )
            ));

        } else {

            http_response_code(500);
            echo json_encode(array('error' => 'Invalid PaymentIntent status'));

        }

        die();
    }

    /**
     * Given a Stripe Object it parses error data and returns it as an array
     *
     * @param object  $intent  Object containing error data. Can be Payment Intent, Setup Intent or a regular Event from a webhook
     * @return array           Error array formatted for other plugin functionalities.
     */
    protected function parse_intent_last_error( $intent ){

        $target_key = 'last_payment_error';

        if( empty( $intent->last_payment_error ) )
            $target_key = 'last_setup_error';

        if( empty( $intent->$target_key ) )
            return array();

        $error = array();

        $error['data'] = array(
            'payment_intent_id' => !empty( $intent->id ) ? $intent->id : '',
            'doc_url'           => !empty( $intent->$target_key->doc_url ) ? $intent->$target_key->doc_url : '',
            'code'              => !empty( $intent->$target_key->code ) ? $intent->$target_key->code : '',
            'decline_code'      => !empty( $intent->$target_key->decline_code ) ? $intent->$target_key->decline_code : '',
        );

        $error['message'] = !empty( $intent->$target_key->message ) ? $intent->$target_key->message : '';
        $error['desc']    = 'stripe response';

        return $error;

    }

    private function return_url_client_secret_matches( $intent ){

        $param    = $intent->object == 'setup_intent' ? 'setup_intent_client_secret' : 'payment_intent_client_secret';
        $supplied = !empty( $_GET[ $param ] ) ? sanitize_text_field( wp_unslash( $_GET[ $param ] ) ) : '';

        return !empty( $intent->client_secret ) && $supplied !== '' && hash_equals( (string) $intent->client_secret, $supplied );

    }

    /**
     * Whether an intent ID from the request is one this plugin stored for the payment or subscription, and no other payment used it
     *
     * @param string      $intent_id
     * @param PMS_Payment $payment
     * @param int         $subscription_id
     * @return bool
     */
    private function can_resume_intent( $intent_id, $payment, $subscription_id ){

        if( !empty( $payment->id ) && $payment->member_subscription_id != $subscription_id )
            return false;

        $stored_intent_ids = array(
            pms_get_member_subscription_meta( $subscription_id, 'pms_stripe_next_action_intent_id', true ),
        );

        if( !empty( $payment->id ) ){
            $stored_intent_ids[] = $payment->transaction_id;
            $stored_intent_ids[] = pms_get_payment_meta( $payment->id, 'pms_stripe_next_action_intent_id', true );
        }

        if( !in_array( $intent_id, array_filter( $stored_intent_ids ), true ) )
            return false;

        foreach( pms_get_payments( array( 'transaction_id' => $intent_id ) ) as $intent_payment ){
            if( empty( $payment->id ) || $intent_payment->id != $payment->id )
                return false;
        }

        return true;

    }

    /**
     * Whether a retrieved intent was created for this payment and subscription and charges the payment's amount
     *
     * @param object      $intent
     * @param PMS_Payment $payment
     * @param int         $subscription_id
     * @return bool
     */
    private function intent_matches_payment( $intent, $payment, $subscription_id ){

        if( empty( $intent->metadata->subscription_id ) || $intent->metadata->subscription_id != $subscription_id )
            return false;

        // A SetupIntent only saves the payment method, so it can't pay for an amount
        if( $intent->object == 'setup_intent' )
            return empty( $payment->id ) || $payment->amount == 0;

        if( empty( $payment->id ) )
            return false;

        // Versions 3.0.9 to 3.1.2 sent payment_id 0
        if( !empty( $intent->metadata->payment_id ) && $intent->metadata->payment_id != $payment->id )
            return false;

        $currency = !empty( $payment->currency ) ? $payment->currency : pms_get_active_currency();

        if( strtolower( $intent->currency ) != strtolower( $currency ) )
            return false;

        // The payment amount is stored in a FLOAT column, which keeps 6 significant digits (12345.67 is read back as 12345.7)
        $tolerance = max( 1, $intent->amount * 0.00001 );

        return abs( $intent->amount - $this->process_amount( $payment->amount, strtoupper( $currency ) ) ) <= $tolerance;

    }

    /**
     * Checks if the current $_POST data matches an user with a failed payment and returns the ID of that payment
     *
     * @return boolean
     */
    private function is_failed_payment_request(){
        if( !isset( $_POST['stripe_token'] ) )
            return false;

        if( isset( $_POST['username'] ) ){
            $user  = sanitize_user( $_POST['username'] );
            $field = 'login';
        } else if( isset( $_POST['email'] ) ){
            $user  = sanitize_email( $_POST['email'] );
            $field = 'email';
        } else
            return false;

        $user = get_user_by( $field, $user );

        if( $user === false )
            return false;

        $payments = pms_get_payments( array( 'user_id' => $user->ID, 'status' => 'failed' ) );


        if( !empty( $payments ) && !empty( $payments[0]->id ) )
            return $payments[0]->id;

        return false;
    }

    /**
     * Updates a customers payment method for a subscription based on the data received
     */
    public function update_customer_payment_method( $member_subscription ){

        if( ! isset( $_REQUEST['pmstkn'] ) || ! wp_verify_nonce( sanitize_text_field( $_REQUEST['pmstkn'] ), 'pms_update_payment_method' ) )
            return false;

        if( empty( $this->stripe_token ) )
            return false;

        if( empty( $member_subscription ) || empty( $_REQUEST['stripe_token'] ) )
            return false;

        $customer = $this->get_customer( $member_subscription->user_id );

        if( empty( $customer )  ){
            pms_errors()->add( 'update_payment_method', __( 'Something went wrong, please try again.', 'paid-member-subscriptions' ) );
            return false;
        }

        $success_message = false;

        try {

            $payment_method = $this->stripe_client->paymentMethods->retrieve( $this->stripe_token );

            $payment_method->attach( [ 'customer' => $customer->id ] );

            // Set card to be redisplayed on the frontend when user is logged in
            $this->stripe_client->paymentMethods->update( $this->stripe_token, [ 'allow_redisplay' => 'always' ] );

            pms_update_member_subscription_meta( $member_subscription->id, '_stripe_card_id', $this->stripe_token );

            $this->save_payment_method_expiration_data( $member_subscription->id, $payment_method );

            pms_add_member_subscription_log( $member_subscription->id, 'subscription_payment_method_updated' );

            $success_message = true;

            do_action( 'pms_payment_method_updated', $member_subscription );

        } catch( Exception $e ) {

            // use pms-errors to write something
            pms_errors()->add( 'update_payment_method', __( 'Something went wrong, please try again.', 'paid-member-subscriptions' ) );

        }

        if( $success_message ){
            $redirect_url = remove_query_arg( array( 'pms-action', 'subscription_plan', 'subscription_id', 'pmstkn' ), pms_get_current_page_url() );

            $redirect_url = add_query_arg( array(
                'pmsscscd'  => base64_encode('update_payment_method'),
                'pmsscsmsg' => pms_store_redirect_message( __( 'Payment method updated successfully.', 'paid-member-subscriptions' ) ),
            ), $redirect_url );


            wp_redirect( esc_url_raw( $redirect_url ) );
            exit;
        }


    }

    public function create_payment_intent( $confirmation_token, $subscription ){

        // Stripe Connect Account
        if( empty( $this->connected_account ) )
            return false;

        $subscription_plan = pms_get_subscription_plan( !empty( $_POST['subscription_plans'] ) ? absint( $_POST['subscription_plans'] ) : $subscription->subscription_plan_id );

        if( empty( $subscription_plan->id ) )
            return false;

        $payment = pms_get_payment( $this->payment_id );

        if( !empty( $payment ) && !empty( $payment->user_id ) ){
            if( empty( $this->user_id ) )
                $this->user_id = $payment->user_id;

            if( empty( $this->user_email )){
                $user = get_userdata( $payment->user_id );
                $this->user_email = $user->user_email;
            }
        }

        // Grab existing Customer if logged-in
        if( is_user_logged_in() ){
            $customer = $this->get_customer( get_current_user_id() );

            if( empty( $customer ) )
                $customer = $this->create_customer();

        } else {
            $customer = $this->create_customer();
        }
        
        $currency = apply_filters( 'pms_stripe_connect_create_payment_intent_currency', $this->currency, $subscription_plan, $payment );

        $args = array(
            'amount'                    => $this->process_amount( pms_calculate_payment_amount( $subscription_plan ), $currency ),
            'currency'                  => $currency,
            'customer'                  => $customer->id,
            'setup_future_usage'        => 'off_session',
            'metadata'                  => array(),
            'confirm'                   => true,
            'confirmation_token'        => $confirmation_token,
            'description'               => $subscription_plan->name,
            'return_url'                => $this->get_offsite_redirect_return_url(),
            'expand'                    => [ 'payment_method' ],
            'automatic_payment_methods' => [ 'enabled' => true ],
            // Stripe requires the WeChat Pay client at confirmation and the ConfirmationToken does not carry it
            'payment_method_options'    => [ 'wechat_pay' => [ 'client' => 'web' ] ],
        );

        if( isset( $_POST['form_type'] ) && $_POST['form_type'] == 'wppb' ){
            $args['return_url'] = add_query_arg( array( 'form_type' => 'wppb', 'form_name' => isset( $_POST['form_name'] ) ? sanitize_text_field( $_POST['form_name'] ) : '' ), $args['return_url'] );
        }

        $args = self::add_intent_metadata( $args, $subscription );

        // Set recurring option based on the whole checkout. PMS General Payments Settings + Subscription Plan specific settings
        $checkout_is_recurring = PMS_Form_Handler::checkout_is_recurring();

        if( $checkout_is_recurring || $subscription_plan->has_installments() )
            $args['setup_future_usage'] = 'off_session';
        else if( !$checkout_is_recurring )
            unset( $args['setup_future_usage'] );

        $args = self::add_application_fee( $args );

        try {
                
            $intent = $this->stripe_client->paymentIntents->create( apply_filters( 'pms_stripe_connect_create_payment_intent_args', $args ), array( 'stripe_account' => $this->connected_account ) );

        } catch( Exception $e ){

            if( !empty( $this->payment_id ) ){
                $payment = pms_get_payment( $this->payment_id );
                $payment->log_data( 'stripe_intent_created' );
            }

            error_log( '[STRIPE]Error creating payment intent: ' . $e->getMessage() );

            $intent_error = $e->getError();

            $error_code = !empty( $intent_error->decline_code ) ? $intent_error->decline_code : ( !empty( $intent_error->code ) ? $intent_error->code : 'card_declined' );

            $payment->log_data( 'payment_failed', $intent_error, $error_code );

            $payment->update( array( 'status' => 'failed' ) );

            return false;

        }

        return $intent;

    }

    public function create_setup_intent( $confirmation_token, $subscription ){

        // Stripe Connect Account
        if( empty( $this->connected_account ) )
            return false;

        $subscription_plan = pms_get_subscription_plan( !empty( $_POST['subscription_plans'] ) ? absint( $_POST['subscription_plans'] ) : $subscription->subscription_plan_id );

        if( empty( $subscription_plan->id ) )
            return false;

        // Necessary for the Create Customer method
        if( !empty( $subscription->user_id ) ){

            if( empty( $this->user_id ) )
                $this->user_id = $subscription->user_id;

            if( empty( $this->user_email ) ){
                $user = get_userdata( $subscription->user_id );
                $this->user_email = $user->user_email;
            }

        }

        // Grab existing Customer if logged-in
        if( is_user_logged_in() ){
            $customer = $this->get_customer( get_current_user_id() );

            if( empty( $customer ) )
                $customer = $this->create_customer();

        } else {
            $customer = $this->create_customer();
        }

        $args = array(
            'customer'                  => $customer->id,
            'metadata'                  => array(),
            'confirm'                   => true,
            'confirmation_token'        => $confirmation_token,
            'automatic_payment_methods' => [ 'enabled' => true ],
            'description'               => $subscription_plan->name,
            'return_url'                => $this->get_offsite_redirect_return_url(),
            'expand'                    => [ 'payment_method' ],
        );

        $args = self::add_intent_metadata( $args, $subscription );

        try {

            $intent = $this->stripe_client->setupIntents->create( apply_filters( 'pms_stripe_connect_create_setup_intent_args', $args ), array( 'stripe_account' => $this->connected_account ) );

        } catch( Exception $e ){

            error_log( '[STRIPE]Error creating setup intent: ' . $e->getMessage() );
            return false;

        }

        return $intent;

    }

    public function add_intent_metadata( $args, $subscription ){

        $target        = isset( $_REQUEST['pmstkn_original'] ) ? 'pmstkn_original' : 'pmstkn';
        $form_location = PMS_Form_Handler::get_request_form_location( $target );

        if( isset( $_REQUEST['payment_intent'] ) && isset( $_REQUEST['pms_stripe_connect_return_url'] ) && $_REQUEST['pms_stripe_connect_return_url'] == 1 )
            $form_location = 'stripe_return_url';

        if( empty( $form_location ) && !is_user_logged_in() )
            $form_location = 'register';

        $is_recurring      = PMS_Form_Handler::checkout_is_recurring();
        $subscription_plan = pms_get_subscription_plan( !empty( $_POST['subscription_plans'] ) ? absint( $_POST['subscription_plans'] ) : $subscription->subscription_plan_id );
        $has_trial         = PMS_Form_Handler::resolve_checkout_has_trial( $subscription->user_id, $subscription_plan, $form_location, $this->gateway_slug, $is_recurring );

        $args['metadata'] = apply_filters( 'pms_stripe_transaction_metadata', array(
            'home_url'             => home_url(),
            'payment_id'           => !empty( $this->payment_id ) ? $this->payment_id : '0',
            'request_location'     => $form_location,
            'subscription_id'      => $subscription->id,
            'subscription_plan_id' => !empty( $subscription_plan->id ) ? $subscription_plan->id : $subscription->subscription_plan_id,
            'home_url'             => home_url(),
            'is_recurring'         => $is_recurring ? 'true' : 'false',
            'has_trial'            => $has_trial ? 'true' : 'false',
        ), $this->payment_id, $subscription, $form_location );

        return $args;

    }

    /**
     * Stripe metadata flags are stored as the strings "true" / "false".
     *
     * @param object $intent
     * @param string $key
     * @return bool
     */
    private function intent_metadata_flag( $intent, $key ) {

        if( empty( $intent->metadata->$key ) )
            return false;

        return $intent->metadata->$key == 'true';

    }

    public function get_offsite_redirect_return_url(){

        $return_url = home_url();
        $account    = pms_get_page( 'account', true );

        if( !empty( $account ) )
            $return_url = $account;

        $return_url = add_query_arg( 'pms_stripe_connect_return_url', 1, $return_url );

        return $return_url;

    }

    /**
     * Plugin-scheduled (psp/off-session) payments: advance billing when the Stripe webhook completes the charge.
     *
     * @param PMS_Member_Subscription $subscription  Subscription being updated.
     * @param array                   $checkout_data Checkout context (unused; signature parity with update_subscription).
     * @return bool
     */
    private function maybe_advance_subscription_after_psp_webhook( $subscription, $checkout_data = array() ) {

        if ( empty( $this->payment_id ) ) {

            do_action( 'pms_after_checkout_is_processed', $subscription, 'psp' );

            return true;

        }

        $payment = pms_get_payment( $this->payment_id );

        if ( empty( $payment->id ) || $payment->status !== 'completed' ) {

            do_action( 'pms_after_checkout_is_processed', $subscription, 'psp' );

            return true;

        }

        if ( ! empty( $subscription->id )
            && ( empty( $subscription->billing_next_payment )
                || strtotime( $subscription->billing_next_payment ) <= time()
                || apply_filters( 'pms_psp_webhook_force_subscription_advance', false, $subscription, $payment ) ) ) {

            $subscription_plan = pms_get_subscription_plan( $subscription->subscription_plan_id );

            if ( ! empty( $subscription_plan->id ) ) {

                $current_billing_cycle = ( $subscription->has_installments() && pms_payment_gateway_supports_cycles( $subscription->payment_gateway ) )
                    ? pms_get_member_subscription_billing_processed_cycles( $subscription->id ) + 1
                    : false;

                $applied = pms_member_subscription_apply_scheduled_renewal_payment_success(
                    $subscription,
                    $payment,
                    $subscription_plan,
                    $current_billing_cycle,
                    true
                );

                if ( $applied ) {
                    do_action( 'pms_cron_after_processing_member_subscription', $subscription, $payment );
                }
            }
        }

        do_action( 'pms_after_checkout_is_processed', $subscription, 'psp' );

        return true;

    }

    private function maybe_apply_payment_skipped_by_webhook( $payment, $subscription_id, $intent ){

        if( $intent->status != 'succeeded' || empty( $intent->metadata->request_location ) )
            return;

        $form_location = $intent->metadata->request_location;
        $subscription  = pms_get_member_subscription( $subscription_id );

        if( empty( $subscription->id ) )
            return;

        $checkout_data = pms_get_payment_meta( $payment->id, 'pms_checkout_data', true );

        if( !is_array( $checkout_data ) )
            $checkout_data = array();

        $checkout_data['subscription_plans'] = $payment->subscription_id;
        $checkout_data['checkout_amount']    = $payment->amount;

        if( $this->update_subscription( $subscription, $form_location, $this->intent_metadata_flag( $intent, 'has_trial' ), $this->intent_metadata_flag( $intent, 'is_recurring' ), $checkout_data, $intent->id ) )
            do_action( 'pms_checkout_after_payment_is_processed', true, $subscription, $form_location );

    }

    public function update_subscription( $subscription, $form_location, $has_trial = false, $is_recurring = false, $checkout_data = array(), $intent_id = '' ){

        if( empty( $subscription ) || empty( $form_location ) )
            return false;

        $payment_id = $this->payment_id;

        if ( $form_location === 'psp' ) {
            return $this->maybe_advance_subscription_after_psp_webhook( $subscription, $checkout_data );
        }

        if( !in_array( $form_location, array( 'register', 'new_subscription', 'register_email_confirmation' ) ) ){

            if( !empty( $checkout_data['subscription_plans'] ) )
                $subscription_plan_id = $checkout_data['subscription_plans'];
            elseif( !empty( $_POST['subscription_plans'] ) )
                $subscription_plan_id = absint( $_POST['subscription_plans'] );
            else
                $subscription_plan_id = $subscription->subscription_plan_id;

            $subscription_plan = pms_get_subscription_plan( $subscription_plan_id );

            if( empty( $subscription_plan->id ) )
                return false;

            $subscription_data = PMS_Form_Handler::get_subscription_data( $subscription->user_id, $subscription_plan, $form_location, true, $this->gateway_slug, $is_recurring, $has_trial );

            $checkout_data['is_recurring']  = $is_recurring;
            $checkout_data['has_trial']     = $has_trial;
            $checkout_data['form_location'] = $form_location;

            $subscription_data = apply_filters( 'pms_process_checkout_subscription_data', $subscription_data, $checkout_data );

            $subscription_data['status'] = 'active';

            // Billing amount needs to be recalculated with all the modifiers that can apply, unless the checkout saved the amount it priced
            if( isset( $checkout_data['billing_amount'] ) )
                $subscription_data['billing_amount'] = $checkout_data['billing_amount'];
            else
                $subscription_data['billing_amount'] = pms_calculate_payment_amount( $subscription_plan, $checkout_data, true );

        } else {

            $subscription_data = array(
                'status'         => 'active',
            );

            if( $is_recurring && !empty( $checkout_data['checkout_amount'] ) ){
                //NOTE: stripe checkout amount is usually in cents, but for some currencies the checkout amount is actually the value that we want to charge
                $zero_decimal_currencies = $this->get_zero_decimal_currencies();

                $currency = pms_get_active_currency();

                if( in_array( $currency, $zero_decimal_currencies ) ){
                    $subscription_data['billing_amount'] = $checkout_data['checkout_amount'];
                }
            }

        }

        if ( $form_location === 'retry_payment' ) {
            $subscription_data['billing_last_payment'] = date( 'Y-m-d H:i:s' );
        }

        if( $form_location == 'gift_subscription' ){

            // Gift Subscriptions 1.9.19 and older read the gifted plan from the request, which the buyer controls. Gift only the plan that was paid for.
            $gift_payment = pms_get_payment( $payment_id );

            if( isset( $_POST['subscription_plans'] ) && !empty( $gift_payment->subscription_id ) )
                $_POST['subscription_plans'] = $gift_payment->subscription_id;

            $subscription_data = apply_filters( 'pms_checkout_subscription_data_before_update', $subscription_data, $subscription, $form_location );

            // Gift Subscriptions sets the gifted plan only once the gift payment is completed. Until then there is
            // nothing to apply, and the purchaser's subscription must not move to plan 0.
            if( empty( $subscription_data['subscription_plan_id'] ) )
                return false;

        }

        if( !empty( $intent_id ) && !$this->claim_intent( $subscription->id, $intent_id ) )
            return false;

        switch( $form_location ) {

            case 'register':
            // new subscription
            case 'new_subscription':
            // register form E-mail Confirmation compatibility
            case 'register_email_confirmation':
            // retry payment
            case 'retry_payment':

                $log_action = true;

                if( $subscription->status == $subscription_data['status'] )
                    $log_action = false;

                $subscription->update( $subscription_data );

                if( isset( $subscription_data['expiration_date'] ) )
                    $args = array( 'until' => $subscription_data['expiration_date'] );
                else if( isset( $subscription_data['billing_next_payment'] ) )
                    $args = array( 'until' => $subscription_data['billing_next_payment'] );
                else
                    $args = array();

                if( $log_action )
                    pms_add_member_subscription_log( $subscription->id, 'subscription_activated', $args );

                break;

            // upgrading the subscription
            case 'upgrade_subscription':
            // downgrade the subscription
            case 'downgrade_subscription':
            // changing the subscription
            case 'change_subscription':

                $log_action = true;

                if( $subscription->subscription_plan_id == $subscription_data['subscription_plan_id'] )
                    $log_action = false;

                do_action( 'pms_psp_before_'. $form_location, $subscription, isset( $payment ) ? $payment : 0, $subscription_data );

                $context = 'change';

                if( $form_location == 'upgrade_subscription' )
                    $context = 'upgrade';
                elseif( $form_location == 'downgrade_subscription' )
                    $context = 'downgrade';

                if( $log_action )
                    pms_add_member_subscription_log( $subscription->id, 'subscription_'. $context .'_success', array( 'old_plan' => $subscription->subscription_plan_id, 'new_plan' => $subscription_data['subscription_plan_id'] ) );

                $subscription->update( $subscription_data );

                do_action( 'pms_psp_after_'. $form_location, $subscription, isset( $payment ) ? $payment : 0 );

                pms_delete_member_subscription_meta( $subscription->id, 'pms_retry_payment' );

                break;

            case 'renew_subscription':

                $expiration_date = pms_get_renew_subscription_expiration_date( $subscription, $subscription_plan );

                /**
                 * Filter the new expiration date of a subscription that is processed through PSP
                 */
                $expiration_date = apply_filters( 'pms_checkout_renew_subscription_expiration_date', $expiration_date, $subscription );

                if( $is_recurring || $subscription->has_installments() ) {
                    $subscription_data['billing_next_payment'] = $expiration_date;
                    $subscription_data['expiration_date']      = '';
                } else {
                    $subscription_data['expiration_date']      = $expiration_date;
                }

                $subscription->update( $subscription_data );

                pms_add_member_subscription_log( $subscription->id, 'subscription_renewed_manually', array( 'until' => $expiration_date ) );

                pms_delete_member_subscription_meta( $subscription->id, 'pms_retry_payment' );

                break;

            // gift subscriptions form
            case 'gift_subscription':

                $subscription->update( $subscription_data );

                do_action( 'pms_gift_subscription_form_after_subscription_update', $subscription, $subscription_data );

                break;

            default:
                break;

        }

        $payment_id = !empty( $payment_id ) ? (int) $payment_id : 0;

        if( pms_claim_checkout_processed( $payment_id ) )
            do_action( 'pms_after_checkout_is_processed', $subscription, $form_location, $payment_id );

        return true;

    }

    //new
    public function output_form_field_stripe_placeholder( $field = array() ) {

        if( $field['type'] != 'stripe_placeholder' )
            return;

        $id = isset( $field['id'] ) ? $field['id'] : '';

        if( pms_stripe_connect_get_account_status() ){

            $output = '';

            $output .= '<div class="pms-spinner__holder"><div class="pms-spinner"></div></div>';

            $output .= '<div id="'. esc_attr( $id ) .'" style="display:none"></div>';

        } else
            $output = '<div id="'. esc_attr( $id ) .'">Before you can accept payments, you need to connect your Stripe Account by going to Dashboard -> Paid Member Subscriptions -> Settings -> Payments -> <a href="'.esc_url( admin_url( 'admin.php?page=pms-settings-page&tab=payments' ) ).'">Gateways</a>.</div>';

        echo $output; //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

    }

    /**
     * Save payment method expiration data
     * 
     * @param int $subscription_id
     * @param object $payment_method
     */
    public function save_payment_method_expiration_data( $subscription_id, $payment_method ){

        if( empty( $subscription_id ) )
            return;

        if( !is_object( $payment_method ) ){
            $payment_method = $this->stripe_client->paymentMethods->retrieve( $payment_method );
        }

        if( !empty( $payment_method ) ){

            if( !empty( $payment_method->type  ) ) {
                pms_update_member_subscription_meta( $subscription_id, 'pms_payment_method_type', $payment_method->type );
            }

            if( !empty( $payment_method->card ) ){

                if( !empty( $payment_method->card->last4 ) )
                    pms_update_member_subscription_meta( $subscription_id, 'pms_payment_method_number', $payment_method->card->last4 );

                if( !empty( $payment_method->card->brand ) )
                    pms_update_member_subscription_meta( $subscription_id, 'pms_payment_method_brand', $payment_method->card->brand );

                if( !empty( $payment_method->card->exp_month ) )
                    pms_update_member_subscription_meta( $subscription_id, 'pms_payment_method_expiration_month', $payment_method->card->exp_month );

                if( !empty( $payment_method->card->exp_year ) )
                    pms_update_member_subscription_meta( $subscription_id, 'pms_payment_method_expiration_year', $payment_method->card->exp_year );
            }

        }

    }

    /**
     * Abort webhook handling when the payment row is missing or was created under a different gateway.
     *
     * @param PMS_Payment $payment Payment loaded from webhook metadata.
     *
     * @return void
     */
    private function webhook_die_unless_payment_gateway_matches( $payment ) {

        if ( empty( $payment ) || empty( $payment->id ) ) {
            die();
        }

        if ( pms_payment_belongs_to_gateway( $payment, $this->gateway_slug ) ) {
            return;
        }

        error_log(
            sprintf(
                '[PMS STRIPE WEBHOOK] Ignoring event: payment %d uses gateway "%s", expected "%s".',
                absint( $payment->id ),
                is_string( $payment->payment_gateway ) ? $payment->payment_gateway : '',
                $this->gateway_slug
            )
        );
        die();

    }

    private function webhook_is_for_this_site( $home_url ) {

        if ( $home_url == home_url() ) {
            return true;
        }

        return preg_replace( '#^https?://#', '', $home_url ) == $this->get_home_without_scheme();

    }

    private function get_home_without_scheme() {

        return preg_replace( '#^https?://#', '', get_option( 'home' ) );

    }

    /**
     * Process Stripe webhook events
     *
     * Handles incoming webhook events from Stripe with optional signature verification.
     * If a webhook signing secret is configured, every request must carry a valid
     * Stripe-Signature header, verified using Stripe's official library to ensure the
     * webhook is genuinely from Stripe. Requests without it are rejected.
     * This protects against replay attacks and unauthorized webhook submissions.
     *
     * If no webhook secret is configured, falls back to legacy verification method
     * for backwards compatibility: the event is fetched from Stripe by its ID with
     * Stripe\Event::retrieve() and the fetched copy is processed, not the posted body.
     *
     * @return void
     */
    public function process_webhooks() {

        if( !isset( $_GET['pay_gate_listener'] ) || $_GET['pay_gate_listener'] != 'stripe' )
            return;

        // Get the input
        $input = @file_get_contents("php://input");

        // Get the webhook secret for signature verification
        $webhook_secret = pms_stripe_connect_get_webhook_secret();

        // Get the signature header
        $sig_header = isset( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ? $_SERVER['HTTP_STRIPE_SIGNATURE'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        // If webhook secret is configured, require signature verification (recommended)
        // A missing Stripe-Signature header fails verification below
        if( !empty( $webhook_secret ) ) {

            try {
                // Verify webhook signature and construct event
                $event = \Stripe\Webhook::constructEvent(
                    $input,
                    $sig_header,
                    $webhook_secret
                );
            } catch( \UnexpectedValueException $e ) {
                // Invalid payload
                error_log( '[PMS STRIPE WEBHOOK] Invalid payload: ' . $e->getMessage() );
                http_response_code( 400 );
                die('Invalid payload');
            } catch( \Stripe\Exception\SignatureVerificationException $e ) {
                // Invalid signature
                error_log( '[PMS STRIPE WEBHOOK] Invalid signature: ' . $e->getMessage() );
                http_response_code( 400 );
                die('Invalid signature');
            }

            // Determine environment from the event
            if( !empty( $event->livemode ) ){
                $api_credentials  = pms_stripe_connect_get_api_credentials();
                $this->secret_key = ( !empty( $api_credentials['secret_key'] ) ? $api_credentials['secret_key'] : '' );
            }

            // Set API key
            \Stripe\Stripe::setApiKey( $this->secret_key );

            $event_id = sanitize_text_field( $event->id );

        } else {
            // Fall back to legacy verification method (without signature verification)
            $event = json_decode( $input );

            if ( ! is_object( $event ) ) {
                error_log( '[PMS STRIPE WEBHOOK] Invalid or empty JSON payload in legacy webhook handler.' );
                http_response_code( 400 );
                die( 'Invalid payload' );
            }

            // make sure live mode webhooks are processed in live mode
            if( !empty( $event->livemode ) ){

                $api_credentials  = pms_stripe_connect_get_api_credentials();
                $this->secret_key = ( !empty( $api_credentials['secret_key'] ) ? $api_credentials['secret_key'] : '' );

            }

            // Set API key
            \Stripe\Stripe::setApiKey( $this->secret_key );

            $event_id = sanitize_text_field( $event->id );

            // Verify that the event was sent by Stripe and process Stripe's copy, never the posted body
            if( !empty( $event_id ) ) {

                try {
                    $event = \Stripe\Event::retrieve( $event_id );
                } catch( Exception $e ) {
                    die();
                }

            } else
                die();
        }

        if( function_exists( 'sleep' ) )
            sleep(3);

        // add an option that we later use to tell the admin that webhooks are configured
        update_option( 'pms_stripe_connect_webhook_connection', strtotime( 'now' ) );

        switch( $event->type ) {
            case 'payment_intent.succeeded':

                $data = $event->data->object;

                if( !empty( $data->metadata->home_url ) && !$this->webhook_is_for_this_site( $data->metadata->home_url ) )
                    die();

                $payment_id = isset( $data->metadata->payment_id ) ? absint( $data->metadata->payment_id ) : 0;

                if ( $payment_id === 0 )
                    die();

                $payment = pms_get_payment( $payment_id );

                $this->webhook_die_unless_payment_gateway_matches( $payment );

                $this->webhook_sync_payment_intent_transaction_id( $payment, $data );

                $payment->log_data( 'stripe_webhook_received', array( 'event_id' => $event_id, 'event_type' => 'payment_intent.succeeded', 'data' => $data->metadata ) );

                if( $payment->status != 'completed' ){
                    $payment->log_data( 'stripe_intent_confirmed' );
                    $payment->update( array( 'status' => 'completed' ) );
                }

                // process subscription
                $this->webhooks_process_subscription( $payment, $data );

                break;
            case 'payment_intent.processing':

                $data = $event->data->object;

                if( !empty( $data->metadata->home_url ) && !$this->webhook_is_for_this_site( $data->metadata->home_url ) )
                    die();

                $payment_id = isset( $data->metadata->payment_id ) ? absint( $data->metadata->payment_id ) : 0;

                if ( $payment_id === 0 )
                    die();

                $payment = pms_get_payment( $payment_id );

                $this->webhook_die_unless_payment_gateway_matches( $payment );

                $this->webhook_sync_payment_intent_transaction_id( $payment, $data );

                $payment->log_data( 'stripe_webhook_received', array( 'event_id' => $event_id, 'event_type' => 'payment_intent.processing', 'data' => $data->metadata ) );

                if( $payment->status != 'completed' )
                    $payment->log_data( 'stripe_intent_processing' );

                $this->webhooks_process_subscription( $payment, $data );

                break;

            case 'payment_intent.payment_failed':

                $data = $event->data->object;

                if( !empty( $data->metadata->home_url ) && !$this->webhook_is_for_this_site( $data->metadata->home_url ) )
                    die();

                $payment_id = isset( $data->metadata->payment_id ) ? absint( $data->metadata->payment_id ) : 0;

                if ( $payment_id === 0 )
                    die();

                $payment = pms_get_payment( $payment_id );

                $this->webhook_die_unless_payment_gateway_matches( $payment );

                $this->webhook_sync_payment_intent_transaction_id( $payment, $data );

                $payment->log_data( 'stripe_webhook_received', array( 'event_id' => $event_id, 'event_type' => 'payment_intent.payment_failed', 'data' => $data->metadata ) );

                if( $payment->status == 'failed' )
                    die();

                $payment->log_data( 'payment_failed', $this->parse_intent_last_error( $data ) );

                $payment->update( array( 'status' => 'failed' ) );

                // Update subscription only if a newer completed payment for the same subscription does not exist
                $payments = pms_get_payments( array( 'member_subscription_id' => $payment->member_subscription_id, 'number' => 1, 'order' => 'DESC' ) );

                if( !empty( $payments ) && !empty( $payments[0] ) ){
                    $existing_payment = $payments[0];

                    if( $payment->id != $existing_payment->id )
                        die();
                }

                $member_subscription = pms_get_member_subscription( $payment->member_subscription_id );

                if( !in_array( $member_subscription->status, array( 'abandoned', 'pending' ) ) )
                    $member_subscription->update( array( 'status' => 'expired' ) );

                break;

            case 'setup_intent.succeeded':

                $data = $event->data->object;

                if( !empty( $data->metadata->home_url ) && !$this->webhook_is_for_this_site( $data->metadata->home_url ) )
                    die();

                $subscription_id = isset( $data->metadata->subscription_id ) ? absint( $data->metadata->subscription_id ) : 0;

                if ( $subscription_id === 0 )
                    die();

                $member_subscription = pms_get_member_subscription( $subscription_id );

                $request_location     = !empty( $data->metadata->request_location ) ? sanitize_text_field( $data->metadata->request_location ) : '';
                $subscription_plan_id = !empty( $data->metadata->subscription_plan_id ) ? absint( $data->metadata->subscription_plan_id ) : 0;

                // Stripe can resend an event for up to 30 days
                $is_pending_intent = pms_stripe_next_action_is_pending( 'subscription', $subscription_id, $data->id, 30 * DAY_IN_SECONDS );

                // A webhook has no $_POST, so without the plan the SetupIntent was created for, a plan change would activate the subscription's current plan
                $plan_is_known = !empty( $subscription_plan_id ) || !in_array( $request_location, array( 'upgrade_subscription', 'downgrade_subscription', 'change_subscription' ) );

                if( $member_subscription->status != 'active' && !empty( $request_location ) && $is_pending_intent && $plan_is_known ){

                    $this->update_subscription(
                        $member_subscription,
                        $request_location,
                        $this->intent_metadata_flag( $data, 'has_trial' ),
                        $this->intent_metadata_flag( $data, 'is_recurring' ),
                        array( 'subscription_plans' => $subscription_plan_id ),
                        $data->id
                    );

                    // Renewals charge the customer the payment method is attached to. Without the return, nothing else saves it.
                    if( !empty( $data->customer ) && is_string( $data->customer ) ){
                        pms_update_member_subscription_meta( $subscription_id, '_stripe_customer_id', sanitize_text_field( $data->customer ) );
                        update_user_meta( $member_subscription->user_id, 'pms_stripe_customer_id', sanitize_text_field( $data->customer ) );
                    }

                }

                // Set correct payment method for SEPA Direct Debit recurring transactions.
                // The initial charge can be made through iDEAL for example, but for subsequent charges, the generated SEPA Debit payment method needs to be used
                $payment_method = $this->get_reusable_payment_method( $data );

                if( !empty( $payment_method ) )
                    pms_update_member_subscription_meta( $member_subscription->id, '_stripe_card_id', sanitize_text_field( $payment_method ) );

                break;

            case 'setup_intent.setup_failed':

                $data = $event->data->object;

                if( !empty( $data->metadata->home_url ) && !$this->webhook_is_for_this_site( $data->metadata->home_url ) )
                    die();

                $subscription_id = isset( $data->metadata->subscription_id ) ? absint( $data->metadata->subscription_id ) : 0;

                if ( $subscription_id === 0 )
                    die();

                $member_subscription = pms_get_member_subscription( $subscription_id );

                pms_add_member_subscription_log( $member_subscription->id, 'stripe_webhook_setup_intent_failed', $this->parse_intent_last_error( $data ) );

                break;

            case 'charge.refunded':

                //get payment id from metadata
                $data = $event->data->object;

                if( !empty( $data->metadata->home_url ) && !$this->webhook_is_for_this_site( $data->metadata->home_url ) )
                    die();

                $payment_id = isset( $data->metadata->payment_id ) ? absint( $data->metadata->payment_id ) : 0;

                if( $payment_id === 0 )
                    die();

                $payment = pms_get_payment( $payment_id );

                $this->webhook_die_unless_payment_gateway_matches( $payment );

                if ( ! empty( $payment->transaction_id ) && ! empty( $data->payment_intent ) ) {
                    $charge_pi = $data->payment_intent;
                    if ( is_object( $charge_pi ) && isset( $charge_pi->id ) ) {
                        $charge_pi = $charge_pi->id;
                    }
                    $charge_pi = is_string( $charge_pi ) ? sanitize_text_field( $charge_pi ) : '';
                    if ( ! empty( $charge_pi ) && $payment->transaction_id !== $charge_pi ) {
                        error_log( '[PMS STRIPE WEBHOOK] Ignoring charge.refunded: PaymentIntent on charge does not match payment transaction_id.' );
                        die();
                    }
                }

                if( $payment->status != 'completed' )
                    die();

                $payment->log_data( 'stripe_webhook_received', array( 'event_id' => $event_id, 'event_type' => 'charge.refunded' ) );

                $payment->log_data( 'stripe_charge_refunded', array( 'data' => $data->metadata ) );

                $this->webhook_refund_payment( $payment, $data->amount_refunded, 'stripe_webhook_subscription_expired' );

                break;

            case 'charge.dispute.closed':

                $data = $event->data->object;

                if( $data->status != 'lost' )
                    die();

                $payment_intent_id = is_string( $data->payment_intent ) ? $data->payment_intent : '';

                if( empty( $payment_intent_id ) )
                    die();

                $payments = pms_get_payments( array( 'transaction_id' => $payment_intent_id, 'number' => 1 ) );

                $payment = !empty( $payments[0] ) ? $payments[0] : null;

                $this->webhook_die_unless_payment_gateway_matches( $payment );

                if( $payment->status == 'refunded' )
                    die();

                $payment->log_data( 'stripe_webhook_received', array( 'event_id' => $event_id, 'event_type' => 'charge.dispute.closed' ) );

                $payment->log_data( 'stripe_dispute_lost', array( 'dispute_id' => sanitize_text_field( $data->id ) ) );

                $this->webhook_refund_payment( $payment, $data->amount, 'stripe_webhook_subscription_expired_dispute' );

                break;

            default:
                break;
        }

        die();

    }

    private function webhook_refund_payment( $payment, $minor_unit_amount, $subscription_log_type ) {

        $refund_amount = $payment->amount;

        if( !empty( $minor_unit_amount ) ){
            $refund_amount = (int) $minor_unit_amount;

            if( !in_array( pms_get_payment_currency( $payment ), $this->get_zero_decimal_currencies(), true ) )
                $refund_amount = $refund_amount / 100;

            $refund_amount = min( $refund_amount, (float) $payment->amount );
        }

        pms_refund_payment( $payment->id, $refund_amount, 'webhook' );

        pms_update_member_subscription_meta( $payment->member_subscription_id, 'pms_retry_payment', 'inactive' );

        $pms_settings = get_option( 'pms_misc_settings', array() );

        if( isset( $pms_settings['gateway-refund-behavior'] ) && $pms_settings['gateway-refund-behavior'] == 1 )
            return;

        $member_subscription = pms_get_member_subscription( $payment->member_subscription_id );

        if( !empty( $member_subscription ) && in_array( $member_subscription->status, array( 'active', 'canceled' ) ) ){
            $member_subscription->update( array( 'status' => 'expired' ) );

            pms_add_member_subscription_log( $member_subscription->id, $subscription_log_type );
        }

    }

    /**
     * Sets the payment's transaction_id from the webhook PaymentIntent id when missing or different.
     *
     * @param object $payment Payment object from {@see pms_get_payment()}.
     * @param object $data    PaymentIntent object from the webhook payload.
     */
    private function webhook_sync_payment_intent_transaction_id( $payment, $data ) {

        if ( empty( $payment ) || empty( $payment->id ) || empty( $data->id ) ) {
            return;
        }

        $intent_id = sanitize_text_field( $data->id );

        if ( ! empty( $payment->transaction_id ) && $payment->transaction_id === $intent_id ) {
            return;
        }

        $payment->update( array( 'transaction_id' => $intent_id ) );

    }

    private function webhooks_process_subscription( $payment, $data ){

        if( empty( $payment ) || empty( $payment->member_subscription_id ) )
            return;

        if( !empty( $data->metadata->request_location ) ){

            $subscription = pms_get_member_subscription( $payment->member_subscription_id );

            $this->payment_id = $payment->id;

            $is_recurring = $this->intent_metadata_flag( $data, 'is_recurring' );
            $has_trial    = $this->intent_metadata_flag( $data, 'has_trial' );

            $checkout_data = pms_get_payment_meta( $payment->id, 'pms_checkout_data', true );

            if( is_array( $checkout_data ) ){
                $checkout_data['subscription_plans'] = $payment->subscription_id;
            } else {
                $checkout_data = array( 'subscription_plans' => $payment->subscription_id );
            }
            
            if( apply_filters( 'pms_stripe_connect_webhooks_always_update_subscription', true, $subscription, $data ) ) {
                $this->update_subscription( $subscription, sanitize_text_field( $data->metadata->request_location ), $has_trial, $is_recurring, $checkout_data, $data->id );
            }

            // A gift subscription goes to the recipient, so neither it nor its owner keeps the buyer's customer and payment method
            if( $data->metadata->request_location == 'gift_subscription' )
                return;

            // Save Customer to Subscription and User if it's not present
            $subscription_customer = pms_get_member_subscription_meta( $subscription->id, '_stripe_customer_id', true );
            $customer              = get_user_meta( $subscription->user_id, 'pms_stripe_customer_id', true );

            if( empty( $subscription_customer ) ){

                if( empty( $customer ) ){
                    $customer = sanitize_text_field( $data->customer );

                    update_user_meta( $subscription->user_id, 'pms_stripe_customer_id', $customer );
                }

                pms_update_member_subscription_meta( $subscription->id, '_stripe_customer_id', $customer );

            }

            // Set correct payment method for SEPA Direct Debit recurring transactions.
            // The initial charge can be made through iDEAL for example, but for subsequent charges, the generated SEPA Debit payment method needs to be used
            $payment_method = $this->get_reusable_payment_method( $data );

            // Update subscription Payment Method
            if( !empty( $payment_method ) ){
                pms_update_member_subscription_meta( $subscription->id, '_stripe_card_id', sanitize_text_field( $payment_method ) );

                $this->save_payment_method_expiration_data( $subscription->id, $payment_method );
            }

        }

    }

    /**
     * This method checks the payment methods of a charge and if it's different than card,
     * it returns the payment method that can be used for future payments
     */
    private function get_alternative_payment_method( $latest_charge ){

        // We always expect one charge per payment intent
        if( empty( $latest_charge ) )
            return false;

        $charge = $this->stripe_client->charges->retrieve( $latest_charge );

        if( empty( $charge->payment_method_details ) )
            return false;

        return $this->get_generated_payment_method( $charge->payment_method_details );

    }

    /**
     * Returns the reusable payment method a single use one generated, based on payment method details
     * coming from a charge or from a setup attempt
     */
    private function get_generated_payment_method( $payment_method_details ){

        if( empty( $payment_method_details->type ) || $payment_method_details->type == 'card' )
            return false;

        $payment_method_type = $payment_method_details->type;

        if( empty( $payment_method_details->$payment_method_type ) || empty( $payment_method_details->$payment_method_type->generated_sepa_debit ) )
            return false;

        return $payment_method_details->$payment_method_type->generated_sepa_debit;

    }

    /**
     * Returns the payment method that should be saved for future payments. Single use payment methods
     * like iDEAL cannot be charged again, so the SEPA Debit method they generate is used instead
     */
    private function get_reusable_payment_method( $intent ){

        $generated = false;

        if( $intent->object == 'payment_intent' && !empty( $intent->latest_charge ) ){

            $generated = $this->get_alternative_payment_method( $intent->latest_charge );

        } else if( $intent->object == 'setup_intent' ){

            $attempts = $this->stripe_client->setupAttempts->all( array( 'setup_intent' => $intent->id, 'limit' => 1 ) );

            if( !empty( $attempts->data[0]->payment_method_details ) )
                $generated = $this->get_generated_payment_method( $attempts->data[0]->payment_method_details );

        }

        if( !empty( $generated ) )
            return is_object( $generated ) ? $generated->id : $generated;

        return is_object( $intent->payment_method ) ? $intent->payment_method->id : $intent->payment_method;

    }

    /**
     * Subscriptions that stored a single use payment method before the generated SEPA Debit one was
     * available cannot be charged again, so the customer's SEPA Debit method replaces it
     */
    private function replace_single_use_payment_method( $subscription_id, $payment_method ){

        $payment_method_type = pms_get_member_subscription_meta( $subscription_id, 'pms_payment_method_type', true );

        if( !in_array( $payment_method_type, array( 'ideal', 'bancontact', 'sofort' ) ) || empty( $this->customer_id ) )
            return $payment_method;

        try {

            $sepa = $this->stripe_client->paymentMethods->all( array( 'customer' => $this->customer_id, 'type' => 'sepa_debit', 'limit' => 1 ) );

        } catch( Exception $e ) {

            return $payment_method;

        }

        if( empty( $sepa->data ) )
            return $payment_method;

        pms_update_member_subscription_meta( $subscription_id, '_stripe_card_id', $sepa->data[0]->id );

        $this->save_payment_method_expiration_data( $subscription_id, $sepa->data[0] );

        pms_add_member_subscription_log( $subscription_id, 'subscription_payment_method_updated' );

        return $sepa->data[0]->id;

    }

    // Nonces and other additions to the form
    /**
     * Display Stripe's publishable key field in the form
     *
     */
    public function field_publishable_key( $output, $pms_settings, $return = true ) {

        $api_credentials = pms_stripe_connect_get_api_credentials();

        if( !empty( $api_credentials['publishable_key'] ) )
            $output .= '<input type="hidden" id="stripe-pk" value="' . esc_attr( $api_credentials['publishable_key'] ) . '" />';

        if( $return )
            return $output;
        else
            echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

    }

    /**
     * Add Publishable Key to the Update Payment Method form
     */
    public function update_payment_form_field_publishable_key( $member_subscription ){

        $this->field_publishable_key( '', get_option( 'pms_payments_settings' ), false );

    }

    /**
     * Add Payment Intent nonce to form
     *
     * @param  string   $output
     * @param  array    $pms_settings
     * @return string
     */
    public function field_ajax_nonces( $output, $pms_settings ) {

        $output .= '<input type="hidden" name="pms_stripe_connect_payment_intent" value=""/>';

        $output .= '<input type="hidden" name="pms_stripe_connect_setup_intent" value=""/>';

        return $output;

    }

    /**
     * Add Update Payment Method nonce to form
     *
     * @param  string   $output
     * @param  array    $pms_settings
     * @return string
     */
    public function field_update_payment_method_nonce( $member_subscription ){

        if( empty( $member_subscription->payment_gateway ) || $member_subscription->payment_gateway != $this->gateway_slug )
            return;

        $setup_intent = $this->create_initial_setup_intent();

        if( !empty( $setup_intent['client_secret'] ) )
            echo '<input type="hidden" name="pms_stripe_connect_setup_intent" value="'. esc_attr( $setup_intent['client_secret'] ) .'"/>';

        echo '<input type="hidden" id="pms-stripe-ajax-update-payment-method-nonce" name="stripe_ajax_update_payment_method_nonce" value="'. esc_attr( wp_create_nonce( 'pms_update_payment_method' ) ) .'"/>';

        if( !empty( $member_subscription->billing_amount ) && !empty( $member_subscription->billing_duration ) && !empty( $member_subscription->billing_duration_unit ) ){

            $subscription_plan = pms_get_subscription_plan( $member_subscription->subscription_plan_id );
            $plan_name         = !empty( $subscription_plan->name ) ? $subscription_plan->name : '';

            // billing_amount is stored in the subscription's currency, which can differ from the visitor's Multiple Currencies selection
            $currency = pms_get_member_subscription_meta( $member_subscription->id, 'currency', true );

            if( empty( $currency ) )
                $currency = pms_get_active_currency();

            // billing_next_payment is stored in UTC, so pass a timestamp the browser can't misread as local time
            $start_date = !empty( $member_subscription->billing_next_payment ) ? strtotime( $member_subscription->billing_next_payment ) : '';

            // Installment subscriptions stop renewing after billing_cycles payments
            $remaining_payments = '';

            if( $member_subscription->has_installments() )
                $remaining_payments = max( 0, (int) $member_subscription->billing_cycles - pms_get_member_subscription_billing_processed_cycles( $member_subscription->id ) );

            if( $remaining_payments !== 0 )
                echo '<input type="hidden" id="pms-stripe-connect-recurring-billing" data-amount="'. esc_attr( $member_subscription->billing_amount ) .'" data-currency="'. esc_attr( $currency ) .'" data-interval_unit="'. esc_attr( $member_subscription->billing_duration_unit ) .'" data-interval_count="'. esc_attr( $member_subscription->billing_duration ) .'" data-label="'. esc_attr( $plan_name ) .'" data-start_date="'. esc_attr( $start_date ) .'" data-remaining_payments="'. esc_attr( $remaining_payments ) .'"/>';

        }

    }

    public function create_initial_setup_intent(){

        if( empty( $this->secret_key ) )
            return;

        // Stripe Connect Account
        if( empty( $this->connected_account ) )
            return;

        // Set API key
        Stripe::setApiKey( $this->secret_key );

        // Grab existing Customer if logged-in
        if( is_user_logged_in() )
            $customer = $this->get_customer( get_current_user_id() );

        $args = array(
            //'customer' => $customer->id,
            'metadata' => array(
                'home_url' => home_url(),
            ),
        );

        if( is_user_logged_in() && !empty( $customer->id ) ){
            $args['customer'] = $customer->id;
        }

        try {

            $intent = \Stripe\SetupIntent::create( $args );

        } catch( Exception $e ){

            return;

        }

        return [
            'client_secret' => $intent->client_secret,
            'id'            => $intent->id,
        ];

    }

    // Extra fields
    /**
     * Register the Credit Card and Billing Details sections
     *
     * @param array  $sections
     * @param string $form_location
     *
     */
    public static function register_form_sections( $sections = array(), $form_location = '' ) {

        if( ! in_array( $form_location, array( 'payment_gateways_after_paygates', 'update_payment_method_stripe_connect', 'update_payment_method_stripe_intents' ) ) )
            return $sections;

        // Add the credit card details if it does not exist
        if( empty( $sections['credit_card_information'] ) ) {

            $sections['credit_card_information'] = array(
                'name'    => 'credit_card_information',
                'element' => 'ul',
                'id'      => 'pms-stripe-connect',
                'class'   => 'pms-paygate-extra-fields pms-paygate-extra-fields-stripe_connect'
            );

        }

        return $sections;

    }


    /**
     * Register the Credit Card and Billing Fields to the checkout forms
     *
     * @param array $fields
     *
     * @return array
     *
     */
    public static function register_form_fields( $fields = array(), $form_location = '' ) {

        if( ! in_array( $form_location, array( 'payment_gateways_after_paygates', 'update_payment_method_stripe_connect', 'update_payment_method_stripe_intents' ) ) )
            return $fields;


        /**
         * Add the Credit Card fields
         *
         */
        $fields['pms_credit_card_heading'] = array(
            'section'         => 'credit_card_information',
            'type'            => 'heading',
            'default'         => '<h3>' . __( 'Payment Details', 'paid-member-subscriptions' ) . '</h3>',
            'element_wrapper' => 'li',
        );

        $fields['pms_credit_card_wrapper'] = array(
            'section' => 'credit_card_information',
            'type'    => 'stripe_placeholder',
            'id'      => 'pms-stripe-payment-elements'  // This type of ID is used to show / hide the section dynamically
        );

        return $fields;

    }

    private function add_application_fee( $args ){

        if( empty( $args ) || empty( $args['amount'] ) )
            return $args;

        if( !empty( $args['currency'] ) ){
            $minimum_amount = $this->get_minimum_fee_amount( $args['currency'] );

            if( $args['amount'] < $this->process_amount( $minimum_amount, $args['currency'] ) )
                return $args;
        }

        $account_country      = pms_stripe_connect_get_account_country();
        $restricted_countries = array(
            'AG', 'AL', 'AM', 'AO', 'AR', 'AZ', 'BA', 'BB', 'BD', 'BF', 'BH', 'BJ', 'BN', 'BO', 'BR', 'BS', 'BT', 'BW', 'BZ', 'CI',
            'CL', 'CO', 'CR', 'CV', 'DJ', 'DM', 'DO', 'DZ', 'EC', 'EG', 'ET', 'FJ', 'FM', 'GA', 'GD', 'GE', 'GH', 'GM', 'GN', 'GQ',
            'GT', 'GY', 'HN', 'ID', 'IL', 'IN', 'IS', 'JM', 'JO', 'KE', 'KG', 'KH', 'KI', 'KR', 'KW', 'KZ', 'LA', 'LC', 'LK', 'LS',
            'MA', 'MC', 'MD', 'ME', 'MG', 'MH', 'MK', 'MN', 'MO', 'MR', 'MU', 'MW', 'MX', 'MY', 'MZ', 'NA', 'NE', 'NG', 'OM', 'PA',
            'PE', 'PG', 'PH', 'PK', 'PY', 'QA', 'RO', 'RS', 'RW', 'SA', 'SB', 'SC', 'SL', 'SM', 'SN', 'SR', 'SV', 'TG', 'TH', 'TJ', 
            'TL', 'TM', 'TN', 'TO', 'TR', 'TT', 'TV', 'TW', 'TZ', 'UY', 'UZ', 'VC', 'VN', 'WS', 'ZA', 'ZM' );

        if( !empty( $account_country ) && in_array( $account_country, $restricted_countries ) )
            return $args;

        $serial_number        = pms_get_serial_number();
        $serial_number_status = pms_get_serial_number_status();

        $fee_percentage = ( empty( $serial_number ) || $serial_number_status != 'valid' ) ? 2 : 0;

        $args['application_fee_amount'] = floor( $args['amount'] * round( floatval( $fee_percentage ), 2 ) / 100 );

        return $args;

    }

    private function get_minimum_fee_amount( $currency = '' ){

        $minimum_amounts = array(
            'USD' => 5.00,
            'EUR' => 5.00,
            'GBP' => 5.00,
            'AUD' => 5.00,
            'CAD' => 5.00,
            'CHF' => 5.00,
            'SEK' => 50.75,
            'NOK' => 54.50,
            'DKK' => 32.00,
            'PLN' => 18.10,
            'HUF' => 1825,
            'CZK' => 112.5,
            'JPY' => 773.1,
            'SGD' => 6.48,
            'HKD' => 39.10,
            'NZD' => 8.20,
            'AED' => 18.36,
            'KWD' => 1.54,
            'BHD' => 1.88,
            'OMR' => 1.92,
            'QAR' => 18.20,
            'TWD' => 157.5,
            'SAR' => 18.75,
            'CNY' => 35.356,
            'UAH' => 180,
            'MVR' => 77.0,
            'RON' => 25,
            'MGA' => 25000
        );

        if( !empty( $minimum_amounts[$currency] ) )
            return $minimum_amounts[$currency];

        return 0;
    }

    // Random Functionalities
    /**
     * Save current payment method fingerprint so it can't be used to access a trial for the
     * given subscription's subscription plan
     *
     * @param  int   $subscription_id   Subscription ID
     * @return void
     */
    public function save_trial_card( $subscription_id, $payment_method ){

        if( empty( $payment_method ) || empty( $subscription_id ) )
            return;

        $member_subscription = pms_get_member_subscription( $subscription_id );

        if( !empty( $member_subscription->subscription_plan_id ) ){

            $subscription_plan = pms_get_subscription_plan( $member_subscription->subscription_plan_id );

            if( !empty( $subscription_plan->trial_duration ) ){

                $plan_fingerprints = get_option( 'pms_used_trial_cards_' . $subscription_plan->id, false );

                if( !empty( $payment_method->card->fingerprint ) ){
                    if( $plan_fingerprints == false )
                        $plan_fingerprints = array( $payment_method->card->fingerprint );
                    else
                        $plan_fingerprints[] = $payment_method->card->fingerprint;
                }

                update_option( 'pms_used_trial_cards_' . $subscription_plan->id, $plan_fingerprints, false );

            }

        }

    }

    /**
     * Determines if trial is valid for the current request subscription plans and payment method
     *
     * Hook: pms_checkout_has_trial
     *
     * @param  boolean
     * @return boolean
     */
    public function disable_trial_if_duplicate_card( $has_trial ){

        if( $has_trial == false || apply_filters( 'pms_disable_trial_if_duplicate_card', false ) )
            return $has_trial;

        // Disable when payments are in test mode
        if( pms_is_payment_test_mode() )
            return $has_trial;

        // Skip if token is not for a payment method
        if( empty( $_POST['stripe_token'] ) || empty( $_POST['subscription_plans'] ) || strpos( sanitize_text_field( $_POST['stripe_token'] ), 'pm_' ) === false )
            return $has_trial;

        $plan = pms_get_subscription_plan( absint( $_POST['subscription_plans'] ) );

        if( empty( $plan->id ) )
            return $has_trial;

        $payment_method = $this->stripe_client->paymentMethods->retrieve( $this->stripe_token );

        if( empty( $payment_method->card->fingerprint ) )
            return $has_trial;

        $used_cards = get_option( 'pms_used_trial_cards_' . $plan->id, false );

        if( empty( $used_cards ) )
            return $has_trial;

        if( in_array( $payment_method->card->fingerprint, $used_cards ) )
            return false;

        return $has_trial;

    }

    public function log_error_data( $exception ) {

        if ( empty( $exception ) ) return;

        $payment = new PMS_Payment( $this->payment_id );

        if ( !method_exists( $payment, 'log_data' ) )
            return;

        $trace = $exception->getTrace();

        //If there's no error code in the exception, use a generic one
        $error_code = 'card_declined';

        $data = array();

        if ( !empty( $trace[0]['args'][0] ) ) {
            $error_obj = json_decode( $trace[0]['args'][0] );

            if( isset( $error_obj->error->payment_intent->id ) ){
                $intent_id = $error_obj->error->payment_intent->id;

                $payment->update( array( 'transaction_id' => $error_obj->error->payment_intent->id ) );
            }

            // generate data array
            if( isset( $error_obj->error ) ){
                $data['data'] = array(
                    'charge_id'         => !empty( $error_obj->error->charge ) ? $error_obj->error->charge : '',
                    'code'              => !empty( $error_obj->error->code ) ? $error_obj->error->code : '',
                    'decline_code'      => !empty( $error_obj->error->decline_code ) ? $error_obj->error->decline_code : '',
                    'doc_url'           => !empty( $error_obj->error->doc_url ) ? $error_obj->error->doc_url : '',
                    'payment_intent_id' => !empty( $error_obj->error->payment_intent->id ) ? $error_obj->error->payment_intent->id : '',
                );
            }

            if ( !empty( $error_obj->error->decline_code ) )
                $error_code = $error_obj->error->decline_code;
            else if ( !empty( $error_obj->error->code ) )
                $error_code = $error_obj->error->code;
        }

        $data['message'] = $exception->getMessage();
        $data['desc']    = 'stripe response';

        $payment->log_data( 'payment_failed', $data, $error_code );
    }

    public function set_account_country( $environment ){

        try {

            $account = $this->stripe_client->accounts->retrieve();

        } catch ( Exception $e ) {

            return false;

        }

        if ( empty( $account ) || empty( $account->country ) )
            return false;

        update_option( 'pms_stripe_connect_account_country_' . $environment, $account->country );

        return $account;

    }

    // Apple Pay, Google Pay, Link
    public function domain_is_registered(){

        if( !class_exists( '\Stripe\Service\PaymentMethodDomainService' ) )
            return [ 'status' => false, 'message' => 'could_not_verify_domain' ];

        // get domains
        try {

            $domains = $this->stripe_client->paymentMethodDomains->all();

        } catch ( Exception $e ) {

            return [ 'status' => false, 'message' => 'could_not_verify_domain' ];

        }

        $current_domain = false;
        $home_host      = $this->get_payment_method_domain_host( pms_get_home_url() );

        // verify if domain exists
        if( !empty( $domains ) && !empty( $home_host ) ) {
            foreach( $domains->autoPagingIterator() as $domain ) {

                if ( $this->get_payment_method_domain_host( $domain->domain_name ) === $home_host ){
                    $current_domain = $domain;
                    break;
                }

            }
        }

        if( empty( $current_domain ) ){
            $current_domain = $this->register_domain();
        }

        if( empty( $current_domain ) || empty( $current_domain->id ) )
            return [ 'status' => false, 'message' => 'could_not_verify_domain' ];

        // check if domain is validated with Apple Pay
        try {

            if( empty( $current_domain->apple_pay ) || $current_domain->apple_pay->status != 'active' ){
                $current_domain = $this->stripe_client->paymentMethodDomains->validate( $current_domain->id );
            }

        } catch ( Exception $e ) {

            return [ 'status' => false, 'message' => 'could_not_verify_domain' ];

        }

        if( !empty( $current_domain ) && $current_domain->enabled == true )
            return true;

        return [ 'status' => false, 'message' => 'domain_not_verified' ];

    }

    public function register_domain(){

        // Stripe expects a base url here without a path, so for multisite with subdirectories for example, we need to remove the directory
        $target_url = pms_get_home_url();

        if( is_null( $this->stripe_client->paymentMethodDomains ) )
            return false;

        $domain = false;

        try {

            $domain = $this->stripe_client->paymentMethodDomains->create( array(
                'domain_name' => $target_url,
            ) );

            if( !empty( $domain->id ) )
                $this->stripe_client->paymentMethodDomains->validate( $domain->id );

        } catch ( Exception $e ) {

            if( !empty( $domain ) && !empty( $domain->id ) )
                return $domain;

            return false;

        }

        return $domain;

    }

    protected function get_payment_method_domain_host( $value ){

        if( !is_string( $value ) || $value === '' )
            return '';

        $normalized = ( strpos( $value, '://' ) === false ) ? 'https://' . $value : $value;
        $host       = wp_parse_url( $normalized, PHP_URL_HOST );

        return is_string( $host ) ? strtolower( $host ) : '';

    }

    //authentication stuff
    protected function generate_auth_url( $intent, $payment ){
        $account_page = pms_get_page( 'account', true );

        //@TODO: add a notice in this case (use an option)
        if( empty( $account_page ) )
            return '';

        $url = add_query_arg( array(
            'pms-action'    => 'authenticate_stripe_payment',
            'pms-intent-id' => $intent->id
        ), $account_page );

        return $url;
    }

    // Profile Builder
    /**
     * Remove success message wrappers from profile builder register form and add
     * payment failed hook
     *
     * @return void
     */
    public function wppb_success_message_wrappers() {

        $payment_id = $this->is_failed_payment_request();

        if( $payment_id !== false ){
            $this->payment_id = $payment_id;

            add_filter( 'wppb_form_message_tpl_start',   '__return_empty_string' );
            add_filter( 'wppb_form_message_tpl_end',     '__return_empty_string' );
            add_filter( 'wppb_register_success_message', array( $this, 'wppb_handle_failed_payment' ) );
        }

    }

    /**
     * Display payment failed error message
     *
     * Hook: wppb_register_success_message
     *
     * @param  string   $content
     * @return function pms_in_stripe_error_message
     */
    public function wppb_handle_failed_payment( $content ){

        return pms_stripe_error_message( $content, 1, $this->payment_id );

    }

    // Customer
    /*
     * Returns the Stripe customer if it exists based on the user_id provided
     *
     * @param int $user_id
     *
     */
    public function get_customer( $user_id = 0 ) {

        if( $user_id == 0 )
            $user_id = $this->user_id;

        try {

            // Get saved Stripe ID
            $customer_stripe_id = get_user_meta( $user_id, 'pms_stripe_customer_id', true );

            // Return if the customer id is missing
            if( empty( $customer_stripe_id ) ){

                // Try to find customer by Email address
                $user = get_userdata( $user_id );

                $customers = $this->stripe_client->customers->all( [ 'email' => $user->user_email, 'limit' => 1 ] );

                if( empty( $customers ) )
                    return false;

                if( isset( $customers->data[0] ) && !empty( $customers->data[0]->id ) )
                    $customer_stripe_id = $customers->data[0]->id;
            }

            // Get customer
            $customer = $this->stripe_client->customers->retrieve( $customer_stripe_id );

            // If empty name on the Stripe Customer try to add it from the website
            if( apply_filters( 'pms_stripe_update_customer_name', true ) && empty( $customer->name ) ){

                $name = $this->get_user_name( $user_id );

                if( !empty( $name ) ){
                    $this->stripe_client->customers->update(
                        $customer_stripe_id,
                        array(
                            'name' => $name
                        )
                    );
                }

            }

            if( isset( $customer->deleted ) && $customer->deleted == true )
                return false;
            else
                return $customer;

        } catch( Exception $e ) {
            return false;
        }

    }

    protected function create_customer() {

        if( empty( $this->connected_account ) )
            return false;

        try {

            $customer = $this->stripe_client->customers->create( array(
                'email'       => !empty( $this->user_email ) ? $this->user_email : '',
                'description' => !empty( $this->user_id ) ? 'User ID: ' . $this->user_id : '',
                'name'        => !empty( $this->user_id ) ? $this->get_user_name( $this->user_id ) : '',
                'address'     => $this->get_billing_details(),
                'metadata'    => !empty( $this->user_id ) ? array( 'user_id' => $this->user_id ) : array(),
            ), array( 'stripe_account' => $this->connected_account ) );

            // Save Stripe customer ID
            if( !empty( $this->user_id ) )
                update_user_meta( $this->user_id, 'pms_stripe_customer_id', $customer->id );

            return $customer;

        } catch( Exception $e ) {

            $this->log_error_data( $e );

            return false;

        }

    }

    protected function update_customer_information( $customer ){

        // Add Customer information
        if( !empty( $_POST['user_id'] ) && !empty( $customer ) ){

            $user = get_user_by( 'ID', absint( $_POST['user_id'] ) );

            if( !is_wp_error( $user ) ){

                $customer_data = array(
                    'email'       => !empty( $user->user_email ) ? strtolower( $user->user_email ) : '',
                    'description' => 'User ID: ' . $user->ID,
                    'name'        => $this->get_user_name( $user->ID ),
                    'address'     => $this->get_usermeta_billing_details( $user->ID ),
                    'metadata'    => array( 'user_id' => $user->ID ),
                );

                try {

                    $this->stripe_client->customers->update(
                        $customer,
                        $customer_data
                    );

                    return true;

                } catch( Exception $e ) {

                    return false;

                }

            }

        }

        return false;

    }

    // protected function get_initial_intent_amount(){

    //     $plans = pms_get_subscription_plans();

    //     $amount = 100;

    //     if( !empty( $plans ) ){
    //         foreach( $plans as $plan ){
    //             if( !empty( $plan->price ) && $plan->price > 1 ){
    //                 $amount = $plan->price;
    //                 break;
    //             }
    //         }
    //     }

    //     return $amount;

    // }

    // LEGACY CLASS ADDITIONS
    /**
     * Send software information to Stripe with each request
     */
    private function set_appinfo() {
        Stripe::setAppInfo(
          "Paid Member Subscriptions (WordPress)",
           PMS_VERSION,
           "https://www.cozmoslabs.com/",
           "pp_partner_Fk2RgE0VrGkLiR"
        );
    }

    public function get_user_name( $user_id ){
        $user = get_userdata( $user_id );

        if( empty( $user ) )
            return '';

        $name = !empty( $user->first_name ) ? $user->first_name . ' ' : '';
        $name .= !empty( $user->last_name ) ? $user->last_name : '';

        return $name;
    }

    /**
     * Checks if billing info is available in $_POST and returns an array with all the info
     * The array is ready to use with the Stripe API (see Customer -> Shipping field)
     */
    public function get_billing_details() {

        $billing_details = array();

        $keys = array(
            'line1'       => 'pms_billing_address',
            'city'        => 'pms_billing_city',
            'postal_code' => 'pms_billing_zip',
            'country'     => 'pms_billing_country',
            'state'       => 'pms_billing_state'
        );

        // First check if we have billing details in the POST data
        if( !empty( $_POST ) ) {
            foreach( $keys as $stripe_key => $pms_key ) {
                if( !empty( $_POST[$pms_key] ) )
                    $billing_details[$stripe_key] = sanitize_text_field( $_POST[$pms_key] );
            }
        }

        // If we don't have all billing details and we have a user_id, try to get them from user meta
        if( empty( $billing_details ) && !empty( $this->user_id ) ) {
            foreach( $keys as $stripe_key => $pms_key ) {
                $meta_value = get_user_meta( $this->user_id, $pms_key, true );
                
                if( !empty( $meta_value ) )
                    $billing_details[$stripe_key] = $meta_value;
            }
        }

        return $billing_details;

    }

    /**
     * Checks if billing info is available in USERMETA and returns an array with all the info
     * The array is ready to use with the Stripe API (see Customer -> Shipping field)
     */
    public function get_usermeta_billing_details( $user_id ) {

        if( empty( $user_id ) )
            return array();

        $billing_details = array();

        $keys = array(
            'line1'       => 'pms_billing_address',
            'city'        => 'pms_billing_city',
            'postal_code' => 'pms_billing_zip',
            'country'     => 'pms_billing_country',
            'state'       => 'pms_billing_state'
        );

        foreach( $keys as $stripe_key => $pms_key ) {

            $meta_value = get_user_meta( $user_id, $pms_key, true );

            if( !empty( $meta_value ) )
                $billing_details[$stripe_key] = $meta_value;
        }

        return $billing_details;

    }

    /**
     * Claims the one application of a checkout to its subscription. The request that writes the subscription
     * claims right before its write, so a request that dies or has nothing to apply leaves the checkout to the next applier.
     *
     * @param int    $subscription_id
     * @param string $intent_id
     *
     * @return bool
     */
    private function claim_intent( $subscription_id, $intent_id ) {

        global $wpdb;

        $meta_id = pms_add_member_subscription_meta( $subscription_id, 'pms_stripe_intent_applied', $intent_id );

        if( empty( $meta_id ) )
            return false;

        $first_meta_id = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(meta_id) FROM {$wpdb->prefix}pms_member_subscriptionmeta WHERE member_subscription_id = %d AND meta_key = %s AND meta_value = %s", $subscription_id, 'pms_stripe_intent_applied', $intent_id ) );

        if( (int) $first_meta_id === (int) $meta_id )
            return true;

        delete_metadata_by_mid( 'member_subscription', $meta_id );

        return false;

    }

    /**
     * Removes the stored Stripe SCA "next action" resume state from a payment and/or its
     * subscription. Called once the intent is confirmed resolved so a request that never
     * reaches a resolved intent leaves the state in place for a genuine retry.
     *
     * @param int $payment_id
     * @param int $subscription_id
     */
    private function delete_next_action_meta( $payment_id = 0, $subscription_id = 0 ) {

        if( !empty( $subscription_id ) ) {
            pms_delete_member_subscription_meta( $subscription_id, 'pms_stripe_next_action' );
            pms_delete_member_subscription_meta( $subscription_id, 'pms_stripe_next_action_intent_id' );
            pms_delete_member_subscription_meta( $subscription_id, 'pms_stripe_next_action_token' );
            pms_delete_member_subscription_meta( $subscription_id, 'pms_stripe_next_action_time' );
        }

        if( !empty( $payment_id ) ) {
            pms_delete_payment_meta( $payment_id, 'pms_stripe_next_action' );
            pms_delete_payment_meta( $payment_id, 'pms_stripe_next_action_intent_id' );
            pms_delete_payment_meta( $payment_id, 'pms_stripe_next_action_token' );
            pms_delete_payment_meta( $payment_id, 'pms_stripe_next_action_time' );
        }

    }
    // END
}