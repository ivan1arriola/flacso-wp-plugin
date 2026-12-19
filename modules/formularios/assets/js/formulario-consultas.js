(function(){
  document.addEventListener('DOMContentLoaded', function(){
    var form = document.getElementById('fc-form');
    if(!form) return;
    form.setAttribute('data-fc-js-v2', '1');

    var submitUI = function(isLoading){
      var btn = form.querySelector('button[type="submit"]');
      var text = form.querySelector('.fc-btn-text');
      var spinner = form.querySelector('.fc-btn-spinner');
      if(btn && spinner && text){
        btn.disabled = isLoading;
        spinner.classList.toggle('d-none', !isLoading);
        text.classList.toggle('d-none', isLoading);
      }
    };

    var hasValidPhone = function(rawValue){
      var raw = (rawValue || '').trim();
      var onlyDigits = raw.replace(/[^0-9]/g, '');
      var allowed = /^[+0-9\s\-\(\)]{2,}$/;
      return raw !== '' && allowed.test(raw) && onlyDigits.length >= 2;
    };

    var validateField = function(field){
      if(!field) return true;
      if(field.id === 'fc_telefono'){
        field.setCustomValidity('');
      }
      var valid = typeof field.checkValidity === 'function' ? field.checkValidity() : true;
      if(valid && field.id === 'fc_telefono' && !hasValidPhone(field.value)){
        field.setCustomValidity('Ingresá un teléfono válido');
        valid = false;
      }
      field.classList.toggle('is-invalid', !valid);
      field.setAttribute('aria-invalid', valid ? 'false' : 'true');
      return valid;
    };

    var fields = Array.prototype.slice.call(form.querySelectorAll('.form-control'));
    fields.forEach(function(field){
      var revalidateIfNeeded = function(){
        if(
          form.classList.contains('was-validated') ||
          field.classList.contains('is-invalid') ||
          field.getAttribute('aria-invalid') === 'true'
        ){
          validateField(field);
        }
      };
      field.addEventListener('input', revalidateIfNeeded);
      field.addEventListener('blur', function(){
        if((field.value || '').trim() !== '' || form.classList.contains('was-validated') || field.classList.contains('is-invalid')){
          validateField(field);
        }
      });
    });

    var clientError = document.getElementById('fc-client-error');
    var clientContact = document.getElementById('fc-client-contact');
    var showClientError = function(message){
      if(!clientError) return;
      clientError.textContent = message || '';
      clientError.classList.toggle('d-none', !message);
      if(clientContact) clientContact.classList.toggle('d-none', !message);
    };

    form.addEventListener('submit', function(e){
      showClientError('');
      if (form.getAttribute('data-fc-available') === '0') {
        e.preventDefault();
        showClientError('El formulario de contacto no está disponible temporalmente.');
        return false;
      }

      var formValid = true;
      var firstInvalid = null;

      fields.forEach(function(field){
        if(!validateField(field)){
          formValid = false;
          if(!firstInvalid){
            firstInvalid = field;
          }
        }
      });

      if (!formValid) {
        e.preventDefault();
        e.stopPropagation();
        if (e.stopImmediatePropagation) {
          e.stopImmediatePropagation();
        }
        form.classList.add('was-validated');
        if (firstInvalid) {
          if (typeof firstInvalid.focus === 'function') {
            firstInvalid.focus();
          }
          if (typeof firstInvalid.reportValidity === 'function') {
            firstInvalid.reportValidity();
          }
        } else if (typeof form.reportValidity === 'function') {
          form.reportValidity();
        }
        return false;
      }

      var tel = document.getElementById('fc_telefono');
      var telFull = document.getElementById('fc_telefono_full');
      if (telFull) {
        telFull.value = tel ? (tel.value || '').trim() : '';
      }

      if (form.getAttribute('data-fc-recaptcha') === '1') {
        e.preventDefault();
        submitUI(true);
        if (typeof window.fcAcquireRecaptchaToken !== 'function') {
          submitUI(false);
          showClientError('No pudimos cargar la verificación de seguridad. Recargá la página e intentá nuevamente.');
          return false;
        }
        window.fcAcquireRecaptchaToken().then(function(token){
          if (!token) {
            submitUI(false);
            showClientError('No pudimos completar la verificación de seguridad. Intentá nuevamente.');
            return;
          }
          var tokenInput = form.querySelector('input[name="fc_recaptcha_token"]');
          if (!tokenInput) {
            tokenInput = document.createElement('input');
            tokenInput.type = 'hidden';
            tokenInput.name = 'fc_recaptcha_token';
            form.appendChild(tokenInput);
          }
          tokenInput.value = token;
          HTMLFormElement.prototype.submit.call(form);
        }).catch(function(){
          submitUI(false);
          showClientError('No pudimos conectar con el servicio de verificación. Intentá nuevamente en unos instantes.');
        });
        return false;
      }

      submitUI(true);
      return true;
    });
  });
})();
