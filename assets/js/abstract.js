/* ICNHAEM-2027 — Abstract Submission Handler */
(function () {
    'use strict';

    var form = document.getElementById('abstractForm');
    if (!form) return;

    var csrfInput = document.getElementById('csrf_token');
    var errBox = document.getElementById('formErrors');
    var errList = document.getElementById('errorList');
    var okBox = document.getElementById('formSuccess');
    var okTempId = document.getElementById('successTempId');
    var commCheck = document.getElementById('comm_author_check');
    var commFields = document.getElementById('commFields');
    var submitBtn = form.querySelector('[type="submit"]');

    /* Thank You Pop-up Modal elements */
    var modal = document.getElementById('submitThankYouModal');
    var modalIdText = document.getElementById('thankYouIdText');
    var modalCopyBtn = document.getElementById('thankYouCopyBtn');
    var modalCloseBtn = document.getElementById('thankYouCloseBtn');

    function fetchCsrf() {
        return fetch('api/abstract.php?csrf=1&t=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d && d.csrf_token && csrfInput) csrfInput.value = d.csrf_token; })
            .catch(function () {});
    }
    fetchCsrf();

    /* Auto-fill full name & email if already logged into Portal (prevents email typos) */
    fetch('api/auth.php?action=me&t=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d && d.logged_in && d.user) {
                var nameEl = document.getElementById('full_name');
                var emailEl = document.getElementById('email');
                if (nameEl && !nameEl.value && d.user.full_name) nameEl.value = d.user.full_name;
                if (emailEl && !emailEl.value && d.user.email) emailEl.value = d.user.email;
            }
        })
        .catch(function () {});

    /* Toggle Corresponding Author fields */
    function syncCommFields() {
        if (!commCheck || !commFields) return;
        var show = commCheck.checked;
        commFields.style.display = show ? 'grid' : 'none';
        commFields.querySelectorAll('input').forEach(function (inp) {
            inp.required = show;
        });
    }
    if (commCheck) {
        commCheck.addEventListener('change', syncCommFields);
        syncCommFields();
    }

    function showErrors(errors) {
        if (!errBox || !errList) return;
        okBox.classList.remove('show');
        errList.innerHTML = '';
        (errors || ['Please check all required fields.']).forEach(function (msg) {
            var li = document.createElement('li');
            li.textContent = msg;
            errList.appendChild(li);
        });
        errBox.classList.add('show');
        errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function openThankYouModal(tempId) {
        if (!modal) return;
        if (modalIdText) modalIdText.textContent = tempId || '';
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
    }

    function closeThankYouModal() {
        if (!modal) return;
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
    }

    if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeThankYouModal);
    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeThankYouModal();
        });
    }
    if (modalCopyBtn && modalIdText) {
        modalCopyBtn.addEventListener('click', function () {
            var txt = (modalIdText.textContent || '').trim();
            if (!txt) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(txt).then(function () {
                    modalCopyBtn.textContent = 'Copied!';
                    setTimeout(function () { modalCopyBtn.textContent = 'Copy ID'; }, 1800);
                }).catch(function () {});
            }
        });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        errBox.classList.remove('show');
        okBox.classList.remove('show');

        var clientErrors = [];
        var fullName = (document.getElementById('full_name').value || '').trim();
        var gender = (document.getElementById('gender').value || '').trim();
        var email = (document.getElementById('email').value || '').trim();
        var mobile = (document.getElementById('mobile').value || '').trim();
        var country = (document.getElementById('country').value || '').trim();
        var institute = (document.getElementById('institute').value || '').trim();
        var title = (document.getElementById('abstract_title').value || '').trim();
        var pref = (document.getElementById('presentation_preference').value || '').trim();
        var fileInput = document.getElementById('abstract_file');
        var agreed = form.querySelector('input[name="agreed"]');

        if (!fullName) clientErrors.push('Full name is required.');
        if (!gender) clientErrors.push('Please select your gender.');
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) clientErrors.push('Please enter a valid e-mail address.');
        if (!mobile) clientErrors.push('Mobile number is required.');
        if (!country) clientErrors.push('Please select your country from the dropdown list.');
        if (!institute) clientErrors.push('Please select or enter your institute / organisation.');
        if (!title) clientErrors.push('Abstract title is required.');
        if (!pref) clientErrors.push('Please select a presentation preference.');
        if (!fileInput || !fileInput.files || !fileInput.files.length) {
            clientErrors.push('Please upload your abstract Word document (.doc or .docx).');
        } else {
            var f = fileInput.files[0];
            if (f.size > 10 * 1024 * 1024) clientErrors.push('Abstract file must be under 10 MB.');
            if (!/\.(doc|docx)$/i.test(f.name)) clientErrors.push('Abstract file must be a .doc or .docx file.');
        }
        if (commCheck && commCheck.checked) {
            if (!(document.getElementById('comm_author_name').value || '').trim()) clientErrors.push('Corresponding author name is required.');
            if (!(document.getElementById('comm_author_email').value || '').trim()) clientErrors.push('Corresponding author e-mail is required.');
            if (!(document.getElementById('comm_author_affiliation').value || '').trim()) clientErrors.push('Corresponding author affiliation is required.');
        }
        if (!agreed || !agreed.checked) clientErrors.push('Please agree to the submission terms before submitting.');

        if (clientErrors.length) {
            showErrors(clientErrors);
            return;
        }

        var origLabel = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting Abstract...';
        }

        fetch('api/abstract.php', {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            cache: 'no-store'
        })
        .then(function (r) {
            return r.json().catch(function () {
                throw new Error('Could not complete submission. Please refresh and try again.');
            });
        })
        .then(function (data) {
            if (data && data.success) {
                var tid = data.temp_id || '';
                if (okTempId) okTempId.textContent = tid;
                okBox.classList.add('show');
                form.reset();
                syncCommFields();
                fetchCsrf();
                okBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                openThankYouModal(tid);
            } else {
                var errs = (data && data.errors && data.errors.length) ? data.errors : [(data && data.error) || 'Submission failed. Please check your entries.'];
                showErrors(errs);
            }
        })
        .catch(function (err) {
            showErrors([err.message || 'Network error while submitting abstract.']);
        })
        .finally(function () {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origLabel;
            }
        });
    });
})();
