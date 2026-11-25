<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * HTML Output for the basic information page
 */
?>

<div class="wrap pms-wrap pms-info-wrap cozmoslabs-wrap">

    <div id="cozmoslabs-basic-info-header" class="cozmoslabs-page-header">
        <div>
            <h1 class="cozmoslabs-page-title"><?php echo esc_html__( 'Paid Member Subscriptions', 'paid-member-subscriptions' ); ?></h1>
            <p class="cozmoslabs-description"><?php printf( esc_html__( 'Accept payments, create subscription plans and restrict content on your website.', 'paid-member-subscriptions' ) ); ?></p>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=pms-dashboard-page&subpage=pms-setup' ) ) ?>" class="pms-setup-wizard-button button primary button-primary button-hero"><?php esc_html_e( 'Open Setup Wizard', 'paid-member-subscriptions' ); ?></a>
        </div>

        <div class="pms-badge">
            <span><?php echo esc_html__( 'Version', 'paid-member-subscriptions' ) . ' ' . esc_html( PMS_VERSION ); ?></span>
        </div>
    </div>

    <div class="cozmoslabs-form-subsection-wrapper">
        <h2 class="cozmoslabs-subsection-title"><?php esc_html_e( 'Membership Made Easy', 'paid-member-subscriptions' ); ?></h2>
        <div>
            <div class="cozmoslabs-form-field-wrapper">
                <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Register', 'paid-member-subscriptions'  ); ?></label>
                <div title='Click to copy' class="pms-shortcode_copy-text"><strong >[pms-register]</strong></div>
                <span style='display: none; margin-left: 10px' class='pms-copy-message'><?php echo esc_html__('Shortcode copied', 'paid-member-subscriptions'); ?></span>
                <p class="cozmoslabs-description cozmoslabs-description-space-left">
                    <?php esc_html_e( 'Add basic registration forms where members can sign-up for a subscription plan. ', 'paid-member-subscriptions' ); ?>
                    <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/shortcodes/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-register#Member_Registration_Form" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                </p>
            </div>

            <div class="cozmoslabs-form-field-wrapper">
                <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Login', 'paid-member-subscriptions' ); ?></label>
                <div title='Click to copy' class="pms-shortcode_copy-text"><strong>[pms-login]</strong></div>
                <span style='display: none; margin-left: 10px' class='pms-copy-message'><?php echo esc_html__('Shortcode copied', 'paid-member-subscriptions'); ?></span>
                <p class="cozmoslabs-description cozmoslabs-description-space-left">
                    <?php esc_html_e( 'Allow members to login.', 'paid-member-subscriptions' ); ?>
                    <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/shortcodes/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-login#Login_Form" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                </p>
            </div>

            <div class="cozmoslabs-form-field-wrapper">
                <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Account', 'paid-member-subscriptions' ); ?></label>
                <div title='Click to copy' class="pms-shortcode_copy-text"><strong>[pms-account]</strong></div>
                <span style='display: none; margin-left: 10px' class='pms-copy-message'><?php echo esc_html__('Shortcode copied', 'paid-member-subscriptions'); ?></span>
                <p class="cozmoslabs-description cozmoslabs-description-space-left">
                    <?php esc_html_e( 'Allow members to edit their account information and manage their subscription plans.', 'paid-member-subscriptions' ); ?>
                    <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/shortcodes/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-account#Member_Account_form" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                </p>
            </div>

            <div class="cozmoslabs-form-field-wrapper">
                <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Restrict Content', 'paid-member-subscriptions' ); ?></label>
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    <div title='Click to copy' class="pms-shortcode_copy-text"><strong>[pms-restrict subscription_plans="9,10"]</strong></div>
                    <span style='display: none; margin-left: 10px' class='pms-copy-message'><?php echo esc_html__('Shortcode copied', 'paid-member-subscriptions'); ?></span>
                    <em style="padding-left: 5px;"><?php  esc_html_e( 'Special content for members subscribed to the subscription plans that have the ID 9 and 10!', 'paid-member-subscriptions' ) ?></em>
                    <div title='Click to copy' class="pms-shortcode_copy-text"><strong>[/pms-restrict]</strong></div>
                    <span style='display: none; margin-left: 10px' class='pms-copy-message'><?php echo esc_html__('Shortcode copied', 'paid-member-subscriptions'); ?></span>
                </div>
                <p class="cozmoslabs-description cozmoslabs-description-space-left">
                    <?php esc_html_e( 'Restrict content using the shortcode or directly from individual posts and pages.', 'paid-member-subscriptions' ); ?>
                    <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/content-restriction/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-restrict-content" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                </p>
            </div>

            <div class="cozmoslabs-form-field-wrapper">
                <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Recover Password', 'paid-member-subscriptions' ); ?></label>
                <div title='Click to copy' class="pms-shortcode_copy-text"><strong>[pms-recover-password]</strong></div>
                <span style='display: none; margin-left: 10px' class='pms-copy-message'><?php echo esc_html__('Shortcode copied', 'paid-member-subscriptions'); ?></span>
                <p class="cozmoslabs-description cozmoslabs-description-space-left">
                    <?php esc_html_e( 'Add a recover password form for your members.', 'paid-member-subscriptions' ); ?>
                    <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/shortcodes/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-reset-password#Recover_Password" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                </p>
            </div>

        </div>
    </div>

    <div class="cozmoslabs-form-subsection-wrapper">
        <div>
            <h2 class="cozmoslabs-subsection-title"><?php esc_html_e( 'Membership Modules', 'paid-member-subscriptions' );?></h2>
        </div>

        <div>
            <div>
                <div>
                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Subscription Plans', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'Create hierarchical subscription plans allowing your members to upgrade from an existing subscription. Shortcode based, offering many options to customize your subscriptions listing.', 'paid-member-subscriptions' ); ?>
                            <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/subscription-plans/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-subscription-plans" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                        </p>
                    </div>

                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Members', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'Overview of all your members and their subscription plans. Easily add/remove members or edit their subscription details.', 'paid-member-subscriptions' ); ?>
                            <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/member-management/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-members" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                        </p>
                    </div>

                </div>

                <div>
                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Payments', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'Keep track of all member payments, payment statuses, purchased subscription plans but also figure out why a Payment failed.', 'paid-member-subscriptions' ); ?>
                            <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/member-payments/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-payments" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                        </p>
                    </div>

                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Settings', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'Set the payment gateway used to accept payments, select messages seen by users when accessing a restricted content page or customize default member emails. Everything is just a few clicks away.', 'paid-member-subscriptions' ); ?>
                            <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/settings/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-settings" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                        </p>
                    </div>
                </div>

                <div>
                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Discount Codes', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'Friction-less discount code creation for running promotions, making price reductions or simply rewarding your users.', 'paid-member-subscriptions' ); ?>
                            <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/discount-codes/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-discount-codes" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
                        </p>
                    </div>
                </div>
            </div>

            <img src="<?php echo esc_url( PMS_PLUGIN_DIR_URL ); ?>assets/images/pms_members_multiple.png" alt="Paid Member Subscriptions Members Page" class="cozmoslabs-section-image" />

        </div>
    </div>

    <div class="cozmoslabs-form-subsection-wrapper">
        <div>
            <h2 class="cozmoslabs-subsection-title"><?php esc_html_e( 'WooCommerce Integration', 'paid-member-subscriptions' );?></h2>
            <p class="cozmoslabs-description">
                <?php esc_html_e( 'Integrates beautifully with WooCommerce, for extended functionality.', 'paid-member-subscriptions' ); ?>
                <a href="https://www.cozmoslabs.com/docs/paid-member-subscriptions/integration-with-other-plugins/woocommerce/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-woocommerce-integration" target="_blank"><?php esc_html_e( 'Learn more', 'paid-member-subscriptions' ); ?></a>
            </p>
        </div>

        <div>
            <div>
                <div>
                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Restrict Product Viewing & Purchasing', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'Control who can see or purchase a WooCommerce product based on logged in status and subscription plan. Easily create products available to members only.', 'paid-member-subscriptions' ); ?>
                        </p>
                    </div>

                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Offer Membership Discounts', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'Offer product discounts to members based on their active subscription. Set discounts globally per subscription plan, or individually per product.', 'paid-member-subscriptions' ); ?>
                        </p>
                    </div>
                </div>

                <div>
                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Settings', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'Make use of the extra flexibility by setting custom restriction messages per product, excluding products on sale from membership discounts, allowing cumulative discounts & more.', 'paid-member-subscriptions' ); ?>
                        </p>
                    </div>

                    <div class="cozmoslabs-form-field-wrapper">
                        <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Product Memberships', 'paid-member-subscriptions' ); ?></label>
                        <p class="cozmoslabs-description cozmoslabs-description-align-right">
                            <?php esc_html_e( 'You can associate Subscription Plans with Products in order to sell them through WooCommerce.', 'paid-member-subscriptions' ); ?>
                        </p>
                    </div>
                </div>
            </div>

            <img src="<?php echo esc_url( PMS_PLUGIN_DIR_URL ); ?>assets/images/pms_woo_member_discount.png" alt="Paid Member Subscriptions WooCommerce Product Member Discount" class="cozmoslabs-section-image" />

        </div>
    </div>

    <div class="cozmoslabs-form-subsection-wrapper">
        <div>
            <h2 class="cozmoslabs-subsection-title"><?php esc_html_e( 'Featured Add-ons', 'paid-member-subscriptions' );?></h2>
            <p class="cozmoslabs-description"><?php esc_html_e( 'Get more functionality by using dedicated Add-ons and tailor Paid Member Subscriptions to your project needs.', 'paid-member-subscriptions' ); ?></p>
        </div>
        <br />
        <div class="cozmoslabs-form-field-wrapper" style="margin-bottom:12px;">
            <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Basic Add-ons', 'paid-member-subscriptions' );?></label>
        </div>
        <?php if( !pms_is_paid_version_active() ) : ?>
            <p class="cozmoslabs-description cozmoslabs-description-upsell" style="width: auto;"><?php printf( wp_kses_post( __( 'These addons extend your WordPress Membership Plugin and are available with the <a href="%s">Basic and PRO</a> versions.', 'paid-member-subscriptions' ) ), 'https://www.cozmoslabs.com/wordpress-paid-member-subscriptions/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-basic-addons-upsell#pricing' ); ?></p>
        <?php endif; ?>

        <div class="pms-basic-info-cards">
            <?php
            $pms_featured_addons = PMS_Submenu_Page_Basic_Info::get_featured_addons();
            foreach( $pms_featured_addons['basic'] as $pms_addon )
                /* translators: %s: comma-separated list of the plans that include the add-on */
                PMS_Submenu_Page_Basic_Info::output_addon_card( $pms_addon, sprintf( __( 'Included in: %s', 'paid-member-subscriptions' ), implode( ', ', array( __( 'Basic', 'paid-member-subscriptions' ), __( 'Pro', 'paid-member-subscriptions' ) ) ) ) );
            ?>
        </div>
        <div>
            <?php if( pms_is_paid_version_active() ) : ?>
                <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=pms-addons-page' ) ); ?>" class="button-primary pms-cta"><?php esc_html_e( 'Activate Basic Add-ons', 'paid-member-subscriptions' ); ?></a></p>
            <?php else : ?>
                <p><a href="https://www.cozmoslabs.com/wordpress-paid-member-subscriptions/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-basic-addons-upsell#pricing" class="button-primary pms-cta"><?php esc_html_e( 'Get Basic Add-ons', 'paid-member-subscriptions' ); ?></a></p>
            <?php endif; ?>
        </div>

        <br />

        <div class="cozmoslabs-form-field-wrapper" style="margin-bottom:12px;">
            <label class="cozmoslabs-form-field-label"><?php esc_html_e( 'Pro Add-ons', 'paid-member-subscriptions' );?></label>
        </div>
        <?php if( !pms_is_paid_version_active() ) : ?>
            <p class="cozmoslabs-description cozmoslabs-description-upsell" style="width: auto;"><?php printf( wp_kses_post( __( 'These addons extend your WordPress Membership Plugin and are available with the <a href="%s">PRO version</a> only.', 'paid-member-subscriptions' ) ), 'https://www.cozmoslabs.com/wordpress-paid-member-subscriptions/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-pro-addons-upsell#pricing' ); ?></p>
        <?php endif; ?>

        <div class="pms-basic-info-cards">
            <?php
            $pms_featured_addons = PMS_Submenu_Page_Basic_Info::get_featured_addons();
            foreach( $pms_featured_addons['pro'] as $pms_addon )
                /* translators: %s: comma-separated list of the plans that include the add-on */
                PMS_Submenu_Page_Basic_Info::output_addon_card( $pms_addon, sprintf( __( 'Included in: %s', 'paid-member-subscriptions' ), __( 'Pro', 'paid-member-subscriptions' ) ) );
            ?>
        </div>

        <div>
            <?php if( pms_is_paid_version_active() ) : ?>
                <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=pms-addons-page' ) ); ?>" class="button-primary pms-cta"><?php esc_html_e( 'Activate Pro Add-ons', 'paid-member-subscriptions' ); ?></a></p>
            <?php else : ?>
                <p><a href="https://www.cozmoslabs.com/wordpress-paid-member-subscriptions/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-pro-addons-upsell#pricing" class="button-primary pms-cta"><?php esc_html_e( 'Get Pro Add-ons', 'paid-member-subscriptions' ); ?></a></p>
            <?php endif; ?>
        </div>

    </div>

    <div class="cozmoslabs-form-subsection-wrapper">
        <h2 class="cozmoslabs-subsection-title"><?php esc_html_e( 'Recommended Plugins', 'paid-member-subscriptions' );?></h2>
        <div class="pms-basic-info-cards">
            <?php
            foreach( array_keys( PMS_Submenu_Page_Basic_Info::get_recommended_plugins() ) as $pms_plugin_slug )
                PMS_Submenu_Page_Basic_Info::output_recommended_plugin_card( $pms_plugin_slug );
            ?>
        </div>
    </div>

    <p class="cozmoslabs-notice-message"><i><?php printf( wp_kses_post( __( 'Paid Member Subscriptions comes with an <a href="%s">extensive documentation</a> to assist you.', 'paid-member-subscriptions' ) ),'https://www.cozmoslabs.com/docs/paid-member-subscriptions/?utm_source=pms-basic-info&utm_medium=client-site&utm_campaign=pms-basic-info-docs' ); ?></i></p>
</div>
