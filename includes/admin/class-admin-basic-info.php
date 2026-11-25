<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Extends core PMS_Submenu_Page base class to create and add a basic information page
 *
 * The basic information page will contain a quick walk through the plugin features
 *
 */
Class PMS_Submenu_Page_Basic_Info extends PMS_Submenu_Page {


    /*
     * Method that initializes the class
     *
     */
    public function init() {

        // Hook the output method to the parent's class action for output instead of overwriting the
        // output method
        add_action( 'pms_output_content_submenu_page_' . $this->menu_slug, array( $this, 'output' ) );

        add_action( 'pms_submenu_page_enqueue_admin_scripts_' . $this->menu_slug, array( $this, 'localize_recommended_plugins_script' ) );
        add_action( 'wp_ajax_pms_recommended_plugin_action', array( $this, 'recommended_plugin_action' ) );

    }


    /*
     * Method to output content in the custom page
     *
     */
    public function output() {

        // Set options
        $this->options = get_option( $this->settings_slug, array() );

        include_once 'views/view-page-basic-info.php';

    }


    /**
     * Free wordpress.org plugins shown under Recommended Plugins, keyed by their wordpress.org slug
     *
     * The first file is the one that gets activated. The other files are paid versions that count as installed.
     *
     * @return array
     */
    public static function get_recommended_plugins() {

        return array(
            'translatepress-multilingual' => array(
                'files'        => array( 'translatepress-multilingual/index.php' ),
                'name'         => 'TranslatePress',
                'url'          => 'https://translatepress.com/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-tp-upsell',
                'image'        => 'pms-trp-cross-promotion.svg',
                'banner_color' => '#006C9B',
                'description'  => __( 'Translate your Paid Member Subscriptions checkout with a WordPress translation plugin that anyone can use.', 'paid-member-subscriptions' ) . ' ' . __( 'It offers a simpler way to translate WordPress sites, with full support for WooCommerce and site builders.', 'paid-member-subscriptions' ),
            ),
            'profile-builder'             => array(
                'files'        => array( 'profile-builder/index.php' ),
                'name'         => 'Profile Builder',
                'url'          => 'https://www.cozmoslabs.com/wordpress-profile-builder/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-pb-upsell',
                'image'        => 'pb-banner.svg',
                'banner_color' => '#E8F2FF',
                'description'  => __( 'Capture more user information on the registration form with the help of Profile Builder\'s custom user profile fields.', 'paid-member-subscriptions' ) . ' ' . __( 'Add an Email Confirmation process to verify your customers accounts.', 'paid-member-subscriptions' ),
            ),
            'wp-webhooks'                 => array(
                'files'        => array( 'wp-webhooks/wp-webhooks.php' ),
                'name'         => 'WP Webhooks',
                'url'          => 'https://wp-webhooks.com/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-wpwh-upsell',
                'image'        => 'addons/wp-webhooks-banner.svg',
                'banner_color' => '#00DC9E',
                'description'  => __( 'Easily create powerful no-code automations that connect your WordPress website, plugins and apps together.', 'paid-member-subscriptions' ),
            ),
        );

    }


    /**
     * Add-ons shown under Featured Add-ons, grouped by the plan that includes them
     *
     * 'banner_color' is the background color of the add-on's banner image, so the card banner can be shorter than the image.
     *
     * @return array
     */
    public static function get_featured_addons() {

        $url = 'https://www.cozmoslabs.com/add-ons/%s/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=%s';

        return array(
            'basic' => array(
                array(
                    'name'         => __( 'LearnDash', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'learndash', 'pms-learndash-addon' ),
                    'image'        => 'add-on-learndash.png',
                    'banner_color' => '#235AF3',
                    'description'  => __( 'Generate revenue from your LMS website by selling access to courses through single or recurring payments. Restrict content of courses, lessons and quizzes to members.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Global Content Restriction', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'global-content-restriction', 'pms-global-content-restriction-addon' ),
                    'image'        => 'add-on-global-content-restriction.png',
                    'banner_color' => '#9136BC',
                    'description'  => __( 'Easy way to add global content restriction rules to subscription plans, based on post type, taxonomy and terms.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Email Reminders', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'email-reminders', 'pms-email-reminders-addon' ),
                    'image'        => 'add-on-email-reminders.png',
                    'banner_color' => '#248D95',
                    'description'  => __( 'Create multiple automated email reminders that are sent to members before or after certain events take place (subscription expires, subscription activated etc.)', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Navigation Menu Filtering', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'navigation-menu-filtering', 'pms-navigation-menu-filtering-addon' ),
                    'image'        => 'add-on-navigation-menu-filtering.png',
                    'banner_color' => '#ECB048',
                    'description'  => __( 'Dynamically display menu items based on logged-in status as well as selected subscription plans.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'bbPress', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'paid-member-subscriptions-bbpress', 'pms-bbpress-addon' ),
                    'image'        => 'pms-addon-bbpress.png',
                    'banner_color' => '#8DC770',
                    'description'  => __( 'Integrate Paid Member Subscriptions with the popular forums plugin, bbPress.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Fixed Period Membership', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'fixed-period-membership', 'pms-fixed-membership-addon' ),
                    'image'        => 'add-on-fixed-period.png',
                    'banner_color' => '#EA7438',
                    'description'  => __( 'The Fixed Period Membership Add-On allows your Subscriptions to end at a specific date.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Pay What You Want', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'pay-what-you-want', 'pms-pay-what-you-want-addon' ),
                    'image'        => 'add-on-pay-what-you-want.png',
                    'banner_color' => '#D7520F',
                    'description'  => __( 'Let subscribers pay what they want by offering a variable pricing option when they purchase a membership plan.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Advanced Subscription Toolkit', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'advanced-subscription-toolkit', 'pms-advanced-subscription-toolkit-addon' ),
                    'image'        => 'add-on-extra-subscription-and-discount-options.png',
                    'banner_color' => '#248D95',
                    'description'  => __( 'Add plan controls and targeted discounts to Paid Member Subscriptions. Limit seats, auto-downgrade on expiry, schedule availability, allow one-time or invite-only plans, and offer upgrade-only, expired-only, or time-locked discounts.', 'paid-member-subscriptions' ),
                ),
            ),
            'pro'   => array(
                array(
                    'name'         => __( 'Order Bumps', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'order-bumps', 'pms-order-bumps-addon' ),
                    'image'        => 'pms-add-on-order-bumps-banner.png',
                    'banner_color' => '#873EFF',
                    'description'  => __( 'Allow customers to add extra subscription plans to the same checkout and purchase them in one transaction.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Gift Subscriptions', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'gift-subscriptions', 'pms-gift-subscriptions-addon' ),
                    'image'        => 'add-on-gift-subscriptions.png',
                    'banner_color' => '#248D95',
                    'description'  => __( 'Enable customers to purchase memberships as gifts with the Gift Subscriptions add-on. Buyers can gift subscription access to their friends and family, and let recipients activate their own accounts with ease.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Content Dripping', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'content-dripping', 'pms-content-dripping-addon' ),
                    'image'        => 'add-on-content-dripping.png',
                    'banner_color' => '#248D95',
                    'description'  => __( 'Create schedules for your content, making posts or categories available for your members only after a certain time has passed since they signed up for a subscription plan.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Multiple Subscriptions / User', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'multiple-subscriptions-per-user', 'pms-multiple-subscriptions-addon' ),
                    'image'        => 'add-on-multiple-subscriptions.png',
                    'banner_color' => '#4D7B45',
                    'description'  => __( 'Setup multiple subscription level blocks and allow members to sign up for more than one subscription plan (one per block).', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Invoices', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'invoices', 'pms-invoices-addon' ),
                    'image'        => 'add-on-invoices.png',
                    'banner_color' => '#873EFF',
                    'description'  => __( 'This add-on allows you and your members to download PDF invoices for each payment that has been completed.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Group Memberships', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'group-memberships', 'pms-group-memberships-addon' ),
                    'image'        => 'add-on-group-memberships.png',
                    'banner_color' => '#873EFF',
                    'description'  => __( 'Sell group subscriptions that contain multiple member seats but are managed and purchased by a single account.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Multiple Currencies', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'multiple-currencies', 'pms-multiple-currencies-addon' ),
                    'image'        => 'add-on-multiple-currencies.png',
                    'banner_color' => '#5688DA',
                    'description'  => __( 'Enable visitors to pay in their local currency, either through automatic location detection or by manually selecting their preferred currency.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Tax & EU VAT', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'tax-eu-vat', 'pms-tax-eu-vat-addon' ),
                    'image'        => 'add-on-tax.png',
                    'banner_color' => '#1B25E3',
                    'description'  => __( 'Collect tax or vat from your users depending on their location, with full control over tax rates and who to charge.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Authorize.Net', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'authorize-net', 'pms-authorize-net-addon' ),
                    'image'        => 'add-on-authorize-net.png',
                    'banner_color' => '#202A45',
                    'description'  => __( 'Collect credit and debit card payments for your membership plans with Authorize.Net, including recurring subscriptions and renewals.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Pro Rate', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'pro-rate', 'pms-pro-rate-addon' ),
                    'image'        => 'add-on-pro-rate.png',
                    'banner_color' => '#248D95',
                    'description'  => __( 'Pro-rate subscription plan Upgrades and Downgrades, offering users a discount based on the remaining time for the current subscription.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Files Restriction', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'paid-member-subscriptions-files-restriction', 'pms-files-restriction-addon' ),
                    'image'        => 'add-on-files-restriction.png',
                    'banner_color' => '#B15AA1',
                    'description'  => __( 'Restrict direct access to media files based on subscription plans making sure only paying members can view them.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Mailchimp', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'mailchimp-paid-member-subscriptions', 'pms-mailchimp-addon' ),
                    'image'        => 'add-on-mailchimp.png',
                    'banner_color' => '#FDD93A',
                    'description'  => __( 'Integrate Mailchimp to keep your membership audience up to date. Automatically add or update subscribers, enable Double Opt-In, and sync custom fields between Mailchimp and member profiles.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Brevo', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'brevo', 'pms-brevo-addon' ),
                    'image'        => 'add-on-brevo.png',
                    'banner_color' => '#0B996E',
                    'description'  => __( 'Sync your members with Brevo to manage contacts smoothly. Automate newsletter subscriptions, use Double Opt-In for compliance, and link custom fields between Brevo and your member data.', 'paid-member-subscriptions' ),
                ),
                array(
                    'name'         => __( 'Pause Subscriptions', 'paid-member-subscriptions' ),
                    'url'          => sprintf( $url, 'pause-subscriptions', 'pms-pause-subscriptions-addon' ),
                    'image'        => 'add-on-pause-subscriptions.png',
                    'banner_color' => '#EA7338',
                    'description'  => __( 'Allow members to pause recurring subscriptions with flexible duration, pause frequency, and resume settings.', 'paid-member-subscriptions' ),
                ),
            ),
        );

    }


    /**
     * Returns the install state of a recommended plugin
     *
     * @param string $slug wordpress.org slug of the plugin
     *
     * @return array 'state' is one of not_installed, inactive, active or network_active. 'file' is the plugin file to act on.
     */
    public static function get_recommended_plugin_state( $slug ) {

        $plugins = self::get_recommended_plugins();

        if( !function_exists( 'get_plugins' ) )
            require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $installed_plugins = get_plugins();
        $installed_file    = '';

        foreach( $plugins[ $slug ]['files'] as $file ) {

            if( !isset( $installed_plugins[ $file ] ) )
                continue;

            if( is_plugin_active_for_network( $file ) )
                return array( 'state' => 'network_active', 'file' => $file );

            if( is_plugin_active( $file ) )
                return array( 'state' => 'active', 'file' => $file );

            if( empty( $installed_file ) )
                $installed_file = $file;

        }

        if( !empty( $installed_file ) )
            return array( 'state' => 'inactive', 'file' => $installed_file );

        return array( 'state' => 'not_installed', 'file' => $plugins[ $slug ]['files'][0] );

    }


    /**
     * Returns the button the current user gets for a recommended plugin, an empty array when they can't act on it
     * (the card links to the plugin's site instead) or null when the card should only show the status
     *
     * @param string $slug wordpress.org slug of the plugin
     *
     * @return array|null
     */
    public static function get_recommended_plugin_button( $slug ) {

        $state = self::get_recommended_plugin_state( $slug );

        switch( $state['state'] ) {

            case 'not_installed':
                if( !current_user_can( 'install_plugins' ) || !current_user_can( 'activate_plugins' ) )
                    return array();

                return array( 'action' => 'install_activate', 'label' => __( 'Install & Activate', 'paid-member-subscriptions' ), 'class' => 'button-primary', 'disabled' => false );

            case 'inactive':
                if( !current_user_can( 'activate_plugin', $state['file'] ) )
                    return array();

                return array( 'action' => 'activate', 'label' => __( 'Activate', 'paid-member-subscriptions' ), 'class' => 'button-primary', 'disabled' => false );

            case 'active':
                // Like the Plugins screen, don't offer to deactivate a plugin that other active plugins require
                if( self::has_active_dependents( $state['file'] ) )
                    return null;

                if( !current_user_can( 'deactivate_plugin', $state['file'] ) )
                    return array();

                return array( 'action' => 'deactivate', 'label' => __( 'Deactivate', 'paid-member-subscriptions' ), 'class' => 'button-secondary', 'disabled' => false );

            default:
                return array( 'action' => '', 'label' => __( 'Network Active', 'paid-member-subscriptions' ), 'class' => 'button-secondary', 'disabled' => true );

        }

    }


    /**
     * Whether other active plugins require the given plugin, e.g. a paid Profile Builder edition requiring the free plugin
     *
     * @param string $file Plugin file, relative to the plugins directory
     *
     * @return bool
     */
    private static function has_active_dependents( $file ) {

        // Plugin dependencies were added in WordPress 6.5
        if( !class_exists( 'WP_Plugin_Dependencies' ) )
            return false;

        WP_Plugin_Dependencies::initialize();

        return WP_Plugin_Dependencies::has_active_dependents( $file );

    }


    /**
     * Outputs the top of a Basic Information card: banner, name, plan label and description
     *
     * @param array  $card  'name', 'url', 'image' (relative to assets/images/), 'banner_color', 'description'
     * @param string $label Plan that includes the plugin or add-on, e.g. Free or Pro
     */
    private static function output_card_top( $card, $label ) {

        $banner_class = substr( $card['image'], -4 ) === '.svg' ? 'pms-basic-info-card-banner' : 'pms-basic-info-card-banner pms-basic-info-card-banner-cover';

        echo '<div class="plugin-card-top">';
            echo '<a class="' . esc_attr( $banner_class ) . '" href="' . esc_url( $card['url'] ) . '" target="_blank" style="background-color: ' . esc_attr( $card['banner_color'] ) . ';">';
                echo '<img src="' . esc_url( PMS_PLUGIN_DIR_URL . 'assets/images/' . $card['image'] ) . '" alt="' . esc_attr( $card['name'] ) . '" />';
            echo '</a>';
            echo '<h3 class="pms-basic-info-card-title"><a href="' . esc_url( $card['url'] ) . '" target="_blank">' . esc_html( $card['name'] ) . '</a></h3>';
            echo '<p class="pms-basic-info-card-label">' . esc_html( $label ) . '</p>';
            echo '<p class="pms-basic-info-card-description">' . esc_html( $card['description'] ) . '</p>';
        echo '</div>';

    }


    /**
     * Outputs a Featured Add-ons card
     *
     * @param array  $addon An item from get_featured_addons()
     * @param string $label Plan that includes the add-on
     */
    public static function output_addon_card( $addon, $label ) {

        echo '<div class="plugin-card pms-basic-info-card">';

            self::output_card_top( $addon, $label );

            echo '<div class="plugin-card-bottom">';
                echo '<span class="pms-basic-info-card-actions">';
                    echo '<a class="button button-secondary" href="' . esc_url( $addon['url'] ) . '" target="_blank">' . esc_html__( 'Learn More', 'paid-member-subscriptions' ) . '</a>';
                echo '</span>';
            echo '</div>';

        echo '</div>';

    }


    /**
     * Outputs a Recommended Plugins card with its status and Install & Activate / Activate / Deactivate button
     *
     * @param string $slug wordpress.org slug of the plugin
     */
    public static function output_recommended_plugin_card( $slug ) {

        $plugins = self::get_recommended_plugins();
        $plugin  = $plugins[ $slug ];
        $state   = self::get_recommended_plugin_state( $slug );
        $button  = self::get_recommended_plugin_button( $slug );

        if( $state['state'] === 'not_installed' ) {
            $icon    = 'dashicons-yes';
            $message = esc_html__( 'Compatible with Paid Member Subscriptions.', 'paid-member-subscriptions' );
        } elseif( $state['state'] === 'inactive' ) {
            $icon    = 'dashicons-no-alt';
            $message = wp_kses_post( __( 'Plugin is <strong>inactive</strong>', 'paid-member-subscriptions' ) );
        } else {
            $icon    = 'dashicons-yes';
            $message = wp_kses_post( __( 'Plugin is <strong>active</strong>', 'paid-member-subscriptions' ) );
        }

        echo '<div class="plugin-card pms-basic-info-card">';

            self::output_card_top( $plugin, __( 'Free', 'paid-member-subscriptions' ) );

            echo '<div class="plugin-card-bottom">';
                echo '<span class="dashicons ' . esc_attr( $icon ) . '"></span>';
                echo '<span class="pms-add-on-message pms-recommended-plugin-message" aria-live="polite">' . $message . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
                echo '<span class="pms-basic-info-card-actions">';
                    echo '<span class="spinner"></span>';

                    // A null button means the card only shows the plugin's status
                    if( is_array( $button ) && empty( $button ) )
                        echo '<a class="button button-secondary" href="' . esc_url( $plugin['url'] ) . '" target="_blank">' . esc_html__( 'Learn More', 'paid-member-subscriptions' ) . '</a>';
                    elseif( is_array( $button ) )
                        echo '<button type="button" class="button ' . esc_attr( $button['class'] ) . ' pms-recommended-plugin-action" data-plugin="' . esc_attr( $slug ) . '" data-action="' . esc_attr( $button['action'] ) . '"' . disabled( $button['disabled'], true, false ) . '>' . esc_html( $button['label'] ) . '</button>';

                echo '</span>';
            echo '</div>';

        echo '</div>';

    }


    /**
     * Passes the nonce and the in-progress labels to the Basic Information script
     *
     */
    public function localize_recommended_plugins_script() {

        wp_localize_script( $this->menu_slug . '-js', 'pms_recommended_plugins', array(
            'nonce'   => wp_create_nonce( 'pms_recommended_plugin_action' ),
            'working' => array(
                'install_activate' => __( 'Installing...', 'paid-member-subscriptions' ),
                'activate'         => __( 'Activating...', 'paid-member-subscriptions' ),
                'deactivate'       => __( 'Deactivating...', 'paid-member-subscriptions' ),
            ),
            'error'        => __( 'Something went wrong. Please try again from the Plugins page.', 'paid-member-subscriptions' ),
            'plugins_link' => __( 'Install it from the Plugins page.', 'paid-member-subscriptions' ),
        ) );

    }


    /**
     * AJAX handler that installs and activates, activates or deactivates a recommended plugin
     *
     * Plugins are installed from wordpress.org through the core plugin installer.
     *
     */
    public function recommended_plugin_action() {

        check_ajax_referer( 'pms_recommended_plugin_action', 'nonce' );

        $slug    = isset( $_POST['plugin'] ) ? sanitize_key( $_POST['plugin'] ) : '';
        $action  = isset( $_POST['plugin_action'] ) ? sanitize_key( $_POST['plugin_action'] ) : '';
        $plugins = self::get_recommended_plugins();

        if( !isset( $plugins[ $slug ] ) || !in_array( $action, array( 'install_activate', 'activate', 'deactivate' ), true ) )
            wp_send_json_error( array( 'message' => __( 'Invalid request.', 'paid-member-subscriptions' ) ), 400 );

        if( !current_user_can( 'activate_plugins' ) )
            wp_send_json_error( array( 'message' => __( 'You are not allowed to manage this plugin.', 'paid-member-subscriptions' ) ), 403 );

        $state = self::get_recommended_plugin_state( $slug );

        if( $action === 'install_activate' ) {

            if( !current_user_can( 'install_plugins' ) )
                wp_send_json_error( array( 'message' => __( 'You are not allowed to install plugins.', 'paid-member-subscriptions' ) ), 403 );

            if( $state['state'] === 'not_installed' ) {

                $installed = $this->install_recommended_plugin( $slug );

                if( is_wp_error( $installed ) )
                    wp_send_json_error( array( 'message' => $installed->get_error_message(), 'plugins_url' => admin_url( 'plugin-install.php?s=' . $slug . '&tab=search&type=term' ) ) );

                $state = self::get_recommended_plugin_state( $slug );

            }

            $action = 'activate';

        }

        if( $action === 'activate' && $state['state'] === 'inactive' ) {

            if( !current_user_can( 'activate_plugin', $state['file'] ) )
                wp_send_json_error( array( 'message' => __( 'You are not allowed to activate this plugin.', 'paid-member-subscriptions' ) ), 403 );

            $activated = activate_plugin( $state['file'] );

            if( is_wp_error( $activated ) )
                wp_send_json_error( array( 'message' => $activated->get_error_message() ) );

        } elseif( $action === 'deactivate' && $state['state'] === 'active' ) {

            if( !current_user_can( 'deactivate_plugin', $state['file'] ) )
                wp_send_json_error( array( 'message' => __( 'You are not allowed to deactivate this plugin.', 'paid-member-subscriptions' ) ), 403 );

            if( self::has_active_dependents( $state['file'] ) )
                wp_send_json_error( array( 'message' => __( 'You cannot deactivate this plugin as other plugins require it.', 'paid-member-subscriptions' ) ) );

            deactivate_plugins( $state['file'] );

        }

        wp_send_json_success();

    }


    /**
     * Installs a plugin from wordpress.org
     *
     * @param string $slug wordpress.org slug of the plugin
     *
     * @return true|WP_Error
     */
    private function install_recommended_plugin( $slug ) {

        if( !current_user_can( 'install_plugins' ) )
            return new WP_Error( 'pms_install_not_allowed', __( 'You are not allowed to install plugins.', 'paid-member-subscriptions' ) );

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

        $api = plugins_api( 'plugin_information', array(
            'slug'   => $slug,
            'fields' => array( 'sections' => false ),
        ) );

        if( is_wp_error( $api ) )
            return $api;

        $skin     = new WP_Ajax_Upgrader_Skin();
        $upgrader = new Plugin_Upgrader( $skin );
        $result   = $upgrader->install( $api->download_link );

        if( is_wp_error( $result ) )
            return $result;

        if( is_wp_error( $skin->result ) )
            return $skin->result;

        if( $skin->get_errors()->has_errors() )
            return new WP_Error( 'pms_install_failed', $skin->get_error_messages() );

        if( !$result )
            return new WP_Error( 'pms_install_failed', __( 'Unable to connect to the filesystem. Please install the plugin from the Plugins page.', 'paid-member-subscriptions' ) );

        wp_clean_plugins_cache();

        return true;

    }


}

function pms_init_basic_info_page() {

    $pms_submenu_page_basic_info = new PMS_Submenu_Page_Basic_Info( 'paid-member-subscriptions', __( 'Basic Information', 'paid-member-subscriptions' ), __( 'Basic Information', 'paid-member-subscriptions' ), 'manage_options', 'pms-basic-info-page', 9);
    $pms_submenu_page_basic_info->init();

}
add_action( 'init', 'pms_init_basic_info_page', 12 );

