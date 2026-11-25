<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'show_user_profile', 'pms_display_subscriptions_details' );
add_action( 'show_user_profile', 'pms_gdpr_agreement' );

add_action( 'edit_user_profile', 'pms_display_subscriptions_details' );
add_action( 'edit_user_profile', 'pms_gdpr_agreement' );

function pms_display_subscriptions_details( $user ){

    echo '<div class="title-section-subscriptions-details">';
    echo '<img src="'. esc_url(PMS_PLUGIN_DIR_URL) . 'assets/images/pms-logo.svg" alt="">' . '<h2>' . esc_html__( 'Subscriptions', 'paid-member-subscriptions' ) . '</h2>';
    echo '</div>';

    $subscriptions = pms_get_member_subscriptions( array( 'user_id' => $user->ID ) );

    if( empty( $subscriptions ) ){

        echo '<p>' . esc_html__('User does not have any subscriptions.', 'paid-member-subscriptions' ) . '</p>';
        echo '<a href="' . esc_url( add_query_arg( array( 'page' => 'pms-members-page', 'subpage' => 'add_subscription', 'member_id' => $user->ID ), admin_url( 'admin.php' ) ) ) . '" class="button-primary">' . esc_html__( 'Add New Subscription', 'paid-member-subscriptions' ) . '</a>';

    } else {

        $date_format = get_option('date_format');
        $gdpr_settings = pms_get_gdpr_settings();

        foreach ( $subscriptions as $subscription ){

            $subscription_plan = pms_get_subscription_plan( $subscription->subscription_plan_id );
?>
            <table class="form-table">
            <tr>
                <th><?php echo esc_html__( 'Plan Name', 'paid-member-subscriptions' ); ?></th>
                <td><?php  echo esc_html( $subscription_plan->name ); ?></td>
            </tr>

            <tr>
                <th><?php echo esc_html__( 'Start Date', 'paid-member-subscriptions' ); ?></th>
                <td>
                    <?php
                        if( !empty( $subscription->start_date ) ){
                            $date_time           = new DateTime( $subscription->start_date );
                            $formated_start_date = $date_time->format( $date_format );
    
                            echo esc_html( $formated_start_date );
                        }
                    ?>
                </td>
            </tr>

            <tr>
                <th><?php echo esc_html__( 'Expiration Date', 'paid-member-subscriptions' ); ?></th>
                <td>
                    <?php
                        $expiration_date = empty( $subscription->expiration_date ) ? $subscription->billing_next_payment : $subscription->expiration_date;

                        if( !empty( $expiration_date ) ){
                            $date_time                = new DateTime( $expiration_date );
                            $formated_expiration_date = $date_time->format( $date_format );

                            echo esc_html( $formated_expiration_date );
                        }
                        else{
                            echo esc_html__( '-', 'paid-member-subscriptions' );
                        }
                    ?>
                </td>
            </tr>
<?php
            if( $subscription->status === 'active' && !empty( $subscription->billing_duration ) && !empty( $subscription->billing_duration_unit ) ){
?>
                <tr>
                    <th><?php echo esc_html__( 'Next Payment Date', 'paid-member-subscriptions' ); ?></th>
                    <td>
                        <?php 
                            if( !empty( $formated_expiration_date ) )
                                echo esc_html( $formated_expiration_date ); 
                        ?>
                    </td>
                </tr>

                <tr>
                    <th><?php echo esc_html__( 'Auto Renewal', 'paid-member-subscriptions' ); ?></th>
                    <td><?php echo esc_html__( 'On', 'paid-member-subscriptions' ); ?></td>
                </tr>
            </table>
<?php
            }
    }
?>

        <table class="form-table">
            <tr>
                <th><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'pms-members-page', 'subpage' => 'edit_member', 'member_id' => $user->ID ), admin_url( 'admin.php' ) ) ) ?>" title="<?php esc_attr_e( 'Edit Member', 'paid-member-subscriptions' ) ?>" class="button-secondary"><?php echo esc_html__( 'Edit Member', 'paid-member-subscriptions' ); ?></a></th>
            </tr>
        </table>

<?php
    }
}

/**
 * Display the GDPR consents a user gave on registration and at checkout
 *
 * @param WP_User $user
 */
function pms_gdpr_agreement( $user ){

    $gdpr_settings     = pms_get_gdpr_settings();
    $checkbox_enabled  = !empty( $gdpr_settings['gdpr_checkbox'] ) && $gdpr_settings['gdpr_checkbox'] === 'enabled';
    $logged_in_enabled = !empty( $gdpr_settings['gdpr_logged_in_users'] ) && $gdpr_settings['gdpr_logged_in_users'] === 'enabled';
    $prefix            = 'pms_gdpr_user_consent_time_for_';
    $agreement_times   = array();

    foreach( get_user_meta( $user->ID ) as $meta_key => $meta_values ){
        if( empty( $meta_values[0] ) )
            continue;

        if( $meta_key === 'pms_gdpr_user_consent_time' || strpos( $meta_key, $prefix ) === 0 )
            $agreement_times[] = (int)$meta_values[0];
    }

    if( empty( $agreement_times ) && !$checkbox_enabled && !$logged_in_enabled )
        return;

    sort( $agreement_times );

    ?>
    <table class="form-table">
        <tr>
            <th><?php echo esc_html__( 'GDPR', 'paid-member-subscriptions' ); ?></th>
            <td>
                <?php
                if( empty( $agreement_times ) ){
                    echo esc_html__( 'Not Agreed', 'paid-member-subscriptions' );
                } else {
                    foreach( $agreement_times as $agreement_time ){
                        $formatted_time = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $agreement_time + ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );

                        echo '<p>' . esc_html__( 'Agreed on ', 'paid-member-subscriptions' ) . esc_html( $formatted_time ) . '</p>';
                    }
                }
                ?>
            </td>
        </tr>
    </table>
    <?php
}