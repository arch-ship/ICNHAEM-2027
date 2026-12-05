/* ICNHAEM-2027 — Registration Form Handler */
(function () {
    'use strict';

    var form = document.getElementById('registrationForm');
    if (!form) return;

    var csrfInput = document.getElementById('csrf_token');
    var errBox = document.getElementById('formErrors');
    var errList = document.getElementById('errorList');
    var okBox = document.getElementById('formSuccess');
    var okRegId = document.getElementById('successRegId');
    var feeCat = document.getElementById('fee_category');
    var feePaid = document.getElementById('fee_paid');
    var studentField = document.getElementById('studentDocField');
    var studentDoc = document.getElementById('student_doc');
    var pubSelect = document.getElementById('publish_journal');
    var absInput = document.getElementById('abstract_id');
    var lookupHint = document.getElementById('lookupResult');
    var submitBtn = form.querySelector('[type="submit"]');

    /* Thank You Pop-up Modal elements */
    var modal = document.getElementById('regThankYouModal');
    var modalIdText = document.getElementById('regThankYouIdText');
    var modalCopyBtn = document.getElementById('regThankYouCopyBtn');
    var modalCloseBtn = document.getElementById('regThankYouCloseBtn');

    function fetchCsrf() {
        return fetch('api/registration.php?csrf=1&t=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d && d.csrf_token && csrfInput) csrfInput.value = d.csrf_token; })
            .catch(function () {});
    }
    fetchCsrf();

    /* Auto-fill full name & email if logged in */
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

    /* Copy-to-clipboard buttons for bank/payment details */
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var val = btn.getAttribute('data-copy') || '';
            if (!val) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(val).then(function () {
                    var prev = btn.textContent;
                    btn.textContent = 'Copied!';
                    setTimeout(function () { btn.textContent = prev; }, 1600);
                }).catch(function () {});
            }
        });
    });

    /* Show student ID proof field for PhD Students & auto-fill INR amount */
    function syncCategory() {
        if (!feeCat) return;
        var val = feeCat.value || '';
        var isPhd = val.indexOf('PhD') !== -1;
        if (studentField) studentField.style.display = isPhd ? 'flex' : 'none';
        if (studentDoc) studentDoc.required = isPhd;

        if (feePaid && !feePaid.value) {
            if (val.indexOf('5,000') !== -1) feePaid.value = '5000';
            else if (val.indexOf('3,000') !== -1) feePaid.value = '3000';
            else if (val.indexOf('2,500') !== -1) feePaid.value = '2500';
        }
    }
    if (feeCat) {
        feeCat.addEventListener('change', syncCategory);
        syncCategory();
    }

    /* Live Abstract ID Lookup */
    var lookupTimer = null;
    if (absInput && lookupHint) {
        absInput.addEventListener('input', function () {
            clearTimeout(lookupTimer);
            var id = (absInput.value || '').trim();
            if (!id) {
                lookupHint.textContent = 'Required if you chose a publication option.';
                lookupHint.style.color = '';
                return;
            }
            if (id.length < 6) return;
            lookupTimer = setTimeout(function () {
                fetch('api/registration.php?lookup_abstract=' + encodeURIComponent(id) + '&t=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d && d.found) {
                            lookupHint.textContent = 'Found: "' + d.title + '" — ' + d.author;
                            lookupHint.style.color = '#166534';
                        } else {
                            lookupHint.textContent = (d && d.error) ? d.error : 'No abstract found with this ID.';
                            lookupHint.style.color = '#B91C1C';
                        }
                    })
                    .catch(function () {});
            }, 450);
        });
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

    function openThankYouModal(regId) {
        if (!modal) return;
        if (modalIdText) modalIdText.textContent = regId || '';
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
    if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeThankYouModal(); });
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
        var partType = (document.getElementById('participation_type').value || '').trim();
        var pubOpt = pubSelect ? (pubSelect.value || '').trim() : '';
        var absId = absInput ? (absInput.value || '').trim() : '';
        var cat = feeCat ? (feeCat.value || '').trim() : '';
        var paid = feePaid ? (feePaid.value || '').trim() : '';
        var pDate = (document.getElementById('payment_date').value || '').trim();
        var txn = (document.getElementById('transaction_id').value || '').trim();
        var payFile = document.getElementById('payment_proof');
        var agreed = form.querySelector('input[name="agreed"]');

        if (!fullName) clientErrors.push('Full name is required.');
        if (!gender) clientErrors.push('Please select your gender.');
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) clientErrors.push('Please enter a valid e-mail address.');
        if (!mobile) clientErrors.push('Mobile number is required.');
        if (!country) clientErrors.push('Please select your country from the dropdown list.');
        if (!institute) clientErrors.push('Please select or enter your institute / organisation.');
        if (!partType) clientErrors.push('Please select your participation type.');
        if (!pubOpt) clientErrors.push('Please select a publication option.');
        if (pubOpt && pubOpt !== 'Registration without publication' && !absId) {
            clientErrors.push('Abstract ID is required when registering with publication.');
        }
        if (!cat) clientErrors.push('Please select a registration category.');
        if (!paid || Number(paid) <= 0) clientErrors.push('Please enter a valid fee amount paid.');
        if (!pDate) clientErrors.push('Date of payment is required.');
        if (!txn) clientErrors.push('Payment transaction ID is required.');
        if (!payFile || !payFile.files || !payFile.files.length) {
            clientErrors.push('Please upload your payment proof (JPG, PNG, or PDF).');
        } else if (payFile.files[0].size > 10 * 1024 * 1024) {
            clientErrors.push('Payment proof file must be under 10 MB.');
        }
        if (cat.indexOf('PhD') !== -1) {
            if (!studentDoc || !studentDoc.files || !studentDoc.files.length) {
                clientErrors.push('Student proof document is required for PhD Students registration.');
            } else if (studentDoc.files[0].size > 10 * 1024 * 1024) {
                clientErrors.push('Student proof file must be under 10 MB.');
            }
        }
        if (!agreed || !agreed.checked) clientErrors.push('Please agree to the registration terms before submitting.');

        if (clientErrors.length) {
            showErrors(clientErrors);
            return;
        }

        var origLabel = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting Registration...';
        }

        fetch('api/registration.php', {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            cache: 'no-store'
        })
        .then(function (r) {
            return r.json().catch(function () {
                throw new Error('Could not complete registration. Please refresh and try again.');
            });
        })
        .then(function (data) {
            if (data && data.success) {
                var rid = data.reg_temp_id || '';
                if (okRegId) okRegId.textContent = rid;
                okBox.classList.add('show');
                form.reset();
                syncCategory();
                fetchCsrf();
                okBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                openThankYouModal(rid);
            } else {
                var errs = (data && data.errors && data.errors.length) ? data.errors : [(data && data.error) || 'Registration failed. Please check your entries.'];
                showErrors(errs);
            }
        })
        .catch(function (err) {
            showErrors([err.message || 'Network error while submitting registration.']);
        })
        .finally(function () {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origLabel;
            }
        });
    });
})();
