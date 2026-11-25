/*
 * Callback that is executed when Google's reCaptcha script loads
 *
 */
pms_recaptcha_callback = function() {

    if( typeof window.pmsRecaptchaCallbackExecuted == "undefined" ){//see if we executed this before

        if( window.pms_recaptcha && window.pms_recaptcha.pms_recaptcha_target_forms && window.pms_recaptcha.pms_recaptcha_target_forms.length > 0 )
            jQuery(document).off('submit', window.pms_recaptcha.pms_recaptcha_target_forms );

        jQuery( jQuery( ".pms-recaptcha" ).closest("form") ).each(function() {

            this.addEventListener("submit", pms_initialize_recaptcha_v3 );

        });
        window.pmsRecaptchaCallbackExecuted = true; // we use this to make sure we only run the callback once
    }

};

function pms_recaptcha_v3_submit_and_halt( form ){

    form.submit();

    return new Promise( () => {} );

}

async function pms_initialize_recaptcha_v3( event = null, current_form = null ){

    if( event ){
        event.preventDefault();
        event.stopPropagation();
    }
    
    let currentForm = this

    if( current_form != null && current_form && current_form[0] ){
        currentForm = current_form[0]
    }

    if( typeof grecaptcha === 'undefined' )
        return event ? pms_recaptcha_v3_submit_and_halt( currentForm ) : true;

    /* Call the disable_form_submit_button function before submitting the form */
    if (typeof disable_form_submit_button === "function") {
        disable_form_submit_button(currentForm);
    }

    return new Promise((resolve) => {
        grecaptcha.ready(async function() {

            var recaptcha_field = jQuery('.pms-recaptcha', currentForm )

            if( !recaptcha_field[0] || !recaptcha_field[0]['dataset'] || !recaptcha_field[0]['dataset']['sitekey'] ){
                if( event )
                    currentForm.submit();
                else
                    return true;
            }

            var sitekey = recaptcha_field[0]['dataset']['sitekey'];

            let token = await grecaptcha.execute(sitekey, {action: "submit"}).then(function(token) {

                let recaptchaResponse = currentForm.elements["g-recaptcha-response"];
                jQuery(recaptchaResponse).val(token); // Set the recaptcha response

                var submitForm = true

                /* don't submit form if PMS gateway is Stripe */
                if( jQuery(".pms_pay_gate[type=radio]", currentForm).length > 0 ){
                    jQuery(".pms_pay_gate", currentForm).each( function(){
                        if( jQuery(this).is(":checked") && !jQuery(this).is(":disabled") && ( jQuery(this).val() == "stripe_connect" || jQuery(this).val() == "stripe_intents" || jQuery(this).val() == "stripe" || jQuery(this).val() == "paypal_connect" || jQuery(this).val() == "authorize_net" ) )
                            submitForm = false
                    })
                } else if( jQuery(".pms_pay_gate[type=hidden]", currentForm).length > 0 ) {

                    if( !jQuery(".pms_pay_gate[type=hidden]", currentForm).is(":disabled") && ( jQuery(".pms_pay_gate[type=hidden]", currentForm).val() == "stripe_connect" || jQuery(".pms_pay_gate[type=hidden]", currentForm).val() == "stripe_intents" || jQuery(".pms_pay_gate[type=hidden]", currentForm).val() == "stripe" || jQuery(".pms_pay_gate[type=hidden]", currentForm).val() == "paypal_connect" || jQuery(".pms_pay_gate[type=hidden]", currentForm).val() == "authorize_net" ) )
                        submitForm = false
                }

                if( submitForm ){

                    /* make sure the data we use to identify the default wp-login form is also submitted */
                    if ( currentForm['wp-submit'] && currentForm['wp-submit'].value !== 0 ){
                        var input = document.createElement("input");
                            input.setAttribute('type', 'hidden');
                            input.setAttribute('name', 'wp-submit');
                            input.setAttribute('value', currentForm['wp-submit']['value'] ?? '' );

                        currentForm.appendChild(input);
                    }

                    currentForm.submit();
                } else {
                    // jQuery(document).trigger( "pms_v3_recaptcha_success", jQuery( ".pms-form-submit input[type=\'submit\']", recaptchaResponse.closest("form") ) );
                    jQuery(document).trigger( "pms_v3_recaptcha_success", currentForm.elements["pms_register"] );
                    // return true;
                }

                resolve( token );

            });

        });
    });

}

jQuery( window ).on( "load", function () {

    // Initialize with a delay
    setTimeout(function() {
        pms_recaptcha_callback();
    }, 500);

} );