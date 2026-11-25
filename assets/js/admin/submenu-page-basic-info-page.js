// Function that copies the shortcode from a text
jQuery(document).ready(function() {
    jQuery('.pms-shortcode_copy-text').click(function (e) {
        e.preventDefault();

        navigator.clipboard.writeText(jQuery(this).text());

        // Show copy message
        var copyMessage = jQuery(this).next('.pms-copy-message');
        copyMessage.fadeIn(400).delay(2000).fadeOut(400);

    })
});

// Installs and activates, activates or deactivates a recommended plugin
jQuery(document).ready(function() {
    jQuery('.pms-recommended-plugin-action').on('click', function () {

        var $button  = jQuery(this);
        var $bottom  = $button.closest('.plugin-card-bottom');
        var $spinner = $bottom.find('.spinner');
        var $message = $bottom.find('.pms-recommended-plugin-message');
        var action   = $button.data('action');

        if( $button.prop('disabled') || !action || typeof pms_recommended_plugins === 'undefined' )
            return;

        $button.prop('disabled', true).text( pms_recommended_plugins.working[action] );
        $spinner.addClass('is-active');

        jQuery.post( ajaxurl, {
            action        : 'pms_recommended_plugin_action',
            nonce         : pms_recommended_plugins.nonce,
            plugin        : $button.data('plugin'),
            plugin_action : action
        }).done( function( response ) {

            // Reload so the page shows the new state and the plugin can run its own first-run redirect
            if( response && response.success ) {
                window.location.reload();
                return;
            }

            pms_recommended_plugin_error( $button, $spinner, $message, response && response.data ? response.data : {} );

        }).fail( function( xhr ) {

            pms_recommended_plugin_error( $button, $spinner, $message, xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data : {} );

        });

    });

    function pms_recommended_plugin_error( $button, $spinner, $message, data ) {

        $spinner.removeClass('is-active');
        $button.prop('disabled', false).text( $button.data('label') );

        $message.siblings('.dashicons').attr( 'class', 'dashicons dashicons-warning pms-recommended-plugin-error' );
        $message.addClass('pms-recommended-plugin-error').text( data.message ? data.message : pms_recommended_plugins.error );

        if( data.plugins_url )
            $message.append( ' ', jQuery('<a>').attr( 'href', data.plugins_url ).text( pms_recommended_plugins.plugins_link ) );

    }

    // Remember each button's label so it can be restored after an error
    jQuery('.pms-recommended-plugin-action').each( function() {
        jQuery(this).data( 'label', jQuery(this).text() );
    });
});
