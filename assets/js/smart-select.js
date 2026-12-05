/* ==========================================================================
   ICNHAEM-2027 — Dynamic Custom Dropdowns, Searchable Comboboxes & Address Parts
   Replaces native <select> menus with BHU-themed dynamic dropdowns across the site,
   powers letter-by-letter filtering for Country, Designation, Department, Institute,
   State & City, handles "Other" reveal boxes, and composes Postal Address parts.
   ========================================================================== */
(function () {
    'use strict';

    /* ---------- Datasets ---------- */
    var COUNTRIES = [
        'Afghanistan','Albania','Algeria','Andorra','Angola','Antigua and Barbuda','Argentina','Armenia','Australia','Austria',
        'Azerbaijan','Bahamas','Bahrain','Bangladesh','Barbados','Belarus','Belgium','Belize','Benin','Bhutan',
        'Bolivia','Bosnia and Herzegovina','Botswana','Brazil','Brunei','Bulgaria','Burkina Faso','Burundi','Cabo Verde','Cambodia',
        'Cameroon','Canada','Central African Republic','Chad','Chile','China','Colombia','Comoros','Congo (Democratic Republic)','Congo (Republic)',
        'Costa Rica','Croatia','Cuba','Cyprus','Czech Republic','Denmark','Djibouti','Dominica','Dominican Republic','Ecuador',
        'Egypt','El Salvador','Equatorial Guinea','Eritrea','Estonia','Eswatini','Ethiopia','Fiji','Finland','France',
        'Gabon','Gambia','Georgia','Germany','Ghana','Greece','Grenada','Guatemala','Guinea','Guinea-Bissau',
        'Guyana','Haiti','Honduras','Hungary','Iceland','India','Indonesia','Iran','Iraq','Ireland',
        'Israel','Italy','Ivory Coast','Jamaica','Japan','Jordan','Kazakhstan','Kenya','Kiribati','Kuwait',
        'Kyrgyzstan','Laos','Latvia','Lebanon','Lesotho','Liberia','Libya','Liechtenstein','Lithuania','Luxembourg',
        'Madagascar','Malawi','Malaysia','Maldives','Mali','Malta','Marshall Islands','Mauritania','Mauritius','Mexico',
        'Micronesia','Moldova','Monaco','Mongolia','Montenegro','Morocco','Mozambique','Myanmar','Namibia','Nauru',
        'Nepal','Netherlands','New Zealand','Nicaragua','Niger','Nigeria','North Korea','North Macedonia','Norway','Oman',
        'Pakistan','Palau','Palestine','Panama','Papua New Guinea','Paraguay','Peru','Philippines','Poland','Portugal',
        'Qatar','Romania','Russia','Rwanda','Saint Kitts and Nevis','Saint Lucia','Saint Vincent and the Grenadines','Samoa','San Marino','Sao Tome and Principe',
        'Saudi Arabia','Senegal','Serbia','Seychelles','Sierra Leone','Singapore','Slovakia','Slovenia','Solomon Islands','Somalia',
        'South Africa','South Korea','South Sudan','Spain','Sri Lanka','Sudan','Suriname','Sweden','Switzerland','Syria',
        'Taiwan','Tajikistan','Tanzania','Thailand','Timor-Leste','Togo','Tonga','Trinidad and Tobago','Tunisia','Turkey',
        'Turkmenistan','Tuvalu','Uganda','Ukraine','United Arab Emirates','United Kingdom','United States','Uruguay','Uzbekistan','Vanuatu',
        'Vatican City','Venezuela','Vietnam','Yemen','Zambia','Zimbabwe'
    ];

    var DESIGNATIONS = [
        'Professor',
        'Associate Professor',
        'Assistant Professor',
        'Emeritus Professor',
        'Head of Department / Dean / Director',
        'Principal Scientist',
        'Senior Scientist',
        'Scientist',
        'Post-Doctoral Fellow',
        'Research Associate',
        'PhD Scholar / Research Scholar',
        'Junior Research Fellow (JRF)',
        'Senior Research Fellow (SRF)',
        'M.Tech / M.Sc. Student',
        'B.Tech / B.Sc. Student',
        'Project Fellow / Technical Assistant',
        'Industry R&D Engineer / Specialist',
        'R&D Manager / Executive',
        'Independent Researcher'
    ];

    var DEPARTMENTS = [
        'Physics',
        'Applied Physics',
        'Chemistry',
        'Applied Chemistry',
        'Materials Science & Engineering',
        'Nanoscience & Nanotechnology',
        'Energy Science & Engineering',
        'Renewable & Sustainable Energy',
        'Chemical Engineering',
        'Metallurgical & Materials Engineering',
        'Mechanical Engineering',
        'Electrical Engineering',
        'Electronics & Communication Engineering',
        'Electrochemistry',
        'Environmental Science & Engineering',
        'Ceramic Engineering',
        'Polymer Science & Technology',
        'Industrial Chemistry',
        'Biotechnology & Bioenergy',
        'Instrumentation & Control Engineering',
        'Condensed Matter Physics',
        'Solid State Physics',
        'Interdisciplinary Energy Studies'
    ];

    var INSTITUTES = [
        'Banaras Hindu University (BHU), Varanasi',
        'Indian Institute of Technology (IIT BHU), Varanasi',
        'Jaypee Institute of Information Technology (JIIT), Noida',
        'Indian Institute of Science (IISc), Bengaluru',
        'Indian Institute of Technology (IIT) Delhi',
        'Indian Institute of Technology (IIT) Bombay',
        'Indian Institute of Technology (IIT) Kanpur',
        'Indian Institute of Technology (IIT) Madras',
        'Indian Institute of Technology (IIT) Kharagpur',
        'Indian Institute of Technology (IIT) Roorkee',
        'Indian Institute of Technology (IIT) Guwahati',
        'Indian Institute of Technology (IIT) Hyderabad',
        'Indian Institute of Technology (IIT) Jodhpur',
        'Indian Institute of Technology (IIT) Indore',
        'Indian Institute of Technology (IIT) Patna',
        'Indian Institute of Technology (IIT) Mandi',
        'Indian Institute of Technology (IIT) Ropar',
        'Indian Institute of Technology (IIT) Gandhinagar',
        'Indian Institute of Technology (IIT) Bhubaneswar',
        'Indian Institute of Technology (IIT) Dhanbad (ISM)',
        'Indian Institute of Technology (IIT) Tirupati',
        'CSIR-National Physical Laboratory (NPL), New Delhi',
        'CSIR-Central Electrochemical Research Institute (CECRI), Karaikudi',
        'CSIR-National Chemical Laboratory (NCL), Pune',
        'CSIR-Indian Institute of Chemical Technology (IICT), Hyderabad',
        'Raja Ramanna Centre for Advanced Technology (RRCAT), Indore',
        'UGC-DAE Consortium for Scientific Research, Indore',
        'Bhabha Atomic Research Centre (BARC), Mumbai',
        'University of Delhi (DU), New Delhi',
        'Jawaharlal Nehru University (JNU), New Delhi',
        'University of Allahabad, Prayagraj',
        'University of Lucknow, Lucknow',
        'Aligarh Muslim University (AMU), Aligarh',
        'Central University of South Bihar (CUSB), Gaya',
        'Mahatma Gandhi Central University (MGCU), Bihar',
        'Central University of Himachal Pradesh (CUHP)',
        'Guru Ghasidas Vishwavidyalaya, Bilaspur',
        'Dr. Ram Manohar Lohia Avadh University (RMLAU), Ayodhya',
        'Motilal Nehru National Institute of Technology (MNNIT), Prayagraj',
        'National Institute of Technology (NIT) Trichy',
        'National Institute of Technology (NIT) Surathkal',
        'National Institute of Technology (NIT) Warangal',
        'National Institute of Technology (NIT) Rourkela',
        'Indian Institute of Science Education and Research (IISER) Pune',
        'Indian Institute of Science Education and Research (IISER) Kolkata',
        'Indian Institute of Science Education and Research (IISER) Mohali',
        'Indian Institute of Science Education and Research (IISER) Bhopal',
        'Indian Statistical Institute (ISI), Kolkata',
        'Jadavpur University, Kolkata',
        'Amity University, Noida',
        'Sharda University, Greater Noida',
        'NIMS University, Jaipur',
        'Ministry of New and Renewable Energy (MNRE), New Delhi',
        'Max Planck Institute, Germany',
        'Helmholtz-Zentrum Hereon, Germany',
        'Johannes Gutenberg University of Mainz, Germany',
        'University of Hamburg, Germany',
        'University of Aveiro, Portugal',
        'Florida Polytechnic University, USA',
        'Michigan Technological University, USA',
        'New York University, USA',
        'University of Connecticut, USA',
        'Seoul National University, South Korea',
        'Yeungnam University, South Korea',
        'University of Santiago, Chile',
        'UQAC, Quebec, Canada'
    ];

    var STATES = [
        'Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana',
        'Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya',
        'Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana',
        'Tripura','Uttar Pradesh','Uttarakhand','West Bengal',
        'Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu',
        'Delhi (NCT)','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry',
        'Baden-Wurttemberg (Germany)','Bavaria (Germany)','Hamburg (Germany)','Rhineland-Palatinate (Germany)',
        'California (USA)','Florida (USA)','Michigan (USA)','New York (USA)','Texas (USA)','Connecticut (USA)',
        'Ontario (Canada)','Quebec (Canada)','England (UK)','Scotland (UK)',
        'Seoul (South Korea)','Tokyo (Japan)','Singapore'
    ];

    var CITIES_BY_STATE = {
        'Uttar Pradesh': ['Varanasi','Noida','Greater Noida','Lucknow','Prayagraj','Kanpur','Ghaziabad','Agra','Aligarh','Gorakhpur','Ayodhya','Jaunpur','Meerut','Bareilly','Jhansi','Mathura','Gyanpur'],
        'Delhi (NCT)': ['New Delhi','Delhi','Dwarka','Rohini'],
        'Maharashtra': ['Mumbai','Pune','Nagpur','Nashik','Thane','Aurangabad'],
        'Karnataka': ['Bengaluru','Mysuru','Mangaluru','Surathkal','Hubballi','Dharwad'],
        'Tamil Nadu': ['Chennai','Coimbatore','Tiruchirappalli','Karaikudi','Madurai','Vellore'],
        'West Bengal': ['Kolkata','Kharagpur','Howrah','Durgapur','Siliguri','Shibpur'],
        'Telangana': ['Hyderabad','Warangal','Secunderabad'],
        'Gujarat': ['Ahmedabad','Gandhinagar','Surat','Vadodara','Rajkot'],
        'Rajasthan': ['Jaipur','Jodhpur','Udaipur','Kota','Pilani','Ajmer'],
        'Madhya Pradesh': ['Indore','Bhopal','Jabalpur','Gwalior','Ujjain'],
        'Bihar': ['Patna','Gaya','Motihari','Bhagalpur','Muzaffarpur'],
        'Uttarakhand': ['Roorkee','Dehradun','Nainital','Haridwar','Rishikesh'],
        'Haryana': ['Gurugram','Faridabad','Sonipat','Kurukshetra','Rohtak','Hisar'],
        'Punjab': ['Chandigarh','Amritsar','Ludhiana','Jalandhar','Patiala','Ropar','Mohali'],
        'Himachal Pradesh': ['Shimla','Mandi','Dharamshala','Kangra','Solan'],
        'Odisha': ['Bhubaneswar','Rourkela','Cuttack','Puri'],
        'Assam': ['Guwahati','Silchar','Tezpur','Jorhat','Dibrugarh'],
        'Chhattisgarh': ['Raipur','Bilaspur','Bhilai','Durg'],
        'Jharkhand': ['Ranchi','Dhanbad','Jamshedpur','Bokaro'],
        'Kerala': ['Thiruvananthapuram','Kochi','Kozhikode','Thrissur'],
        'Andhra Pradesh': ['Visakhapatnam','Tirupati','Vijayawada','Guntur','Bapatla']
    };

    var ALL_CITIES = (function () {
        var set = {};
        var list = [];
        function add(c) {
            if (!set[c]) { set[c] = true; list.push(c); }
        }
        Object.keys(CITIES_BY_STATE).forEach(function (st) {
            CITIES_BY_STATE[st].forEach(add);
        });
        [
            'Panaji','Imphal','Shillong','Aizawl','Kohima','Gangtok','Agartala','Itanagar','Srinagar','Jammu','Leh','Puducherry',
            'Berlin','Munich','Hamburg','Mainz','Geesthacht','Dresden','Stuttgart',
            'New York','Los Angeles','San Francisco','Chicago','Boston','Houston','Lakeland','Storrs','Houghton',
            'London','Oxford','Cambridge','Edinburgh','Manchester',
            'Toronto','Montreal','Quebec City','Vancouver',
            'Seoul','Gyeongsan','Busan','Tokyo','Osaka','Singapore','Aveiro','Lisbon','Amsterdam','Eindhoven','Vienna','Istanbul','Santiago','Sydney','Melbourne','Dubai','Doha'
        ].forEach(add);
        list.sort(function (a, b) { return a.localeCompare(b); });
        return list;
    })();

    var DATASETS = {
        country: COUNTRIES,
        designation: DESIGNATIONS,
        department: DEPARTMENTS,
        institute: INSTITUTES,
        state: STATES,
        city: ALL_CITIES
    };

    /* ---------- Shared Floating Menu Manager ---------- */
    var activeInstance = null;

    function closeActive() {
        if (activeInstance) {
            activeInstance.close();
            activeInstance = null;
        }
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function highlightMatch(text, query) {
        if (!query) return escapeHtml(text);
        var idx = text.toLowerCase().indexOf(query.toLowerCase());
        if (idx === -1) return escapeHtml(text);
        return escapeHtml(text.slice(0, idx)) +
            '<mark class="ss-match">' + escapeHtml(text.slice(idx, idx + query.length)) + '</mark>' +
            escapeHtml(text.slice(idx + query.length));
    }

    function positionMenu(anchorEl, menuEl, minWidth) {
        var rect = anchorEl.getBoundingClientRect();
        var vw = window.innerWidth || document.documentElement.clientWidth;
        var vh = window.innerHeight || document.documentElement.clientHeight;
        var width = Math.max(rect.width, minWidth || 0);
        if (width > vw - 16) width = vw - 16;

        var left = rect.left;
        if (left + width > vw - 8) left = Math.max(8, vw - width - 8);

        menuEl.style.width = width + 'px';
        menuEl.style.left = left + 'px';

        var spaceBelow = vh - rect.bottom - 12;
        var spaceAbove = rect.top - 12;
        var maxH = 264;

        if (spaceBelow < 170 && spaceAbove > spaceBelow) {
            var h = Math.min(maxH, Math.max(120, spaceAbove));
            menuEl.style.maxHeight = h + 'px';
            menuEl.style.top = 'auto';
            menuEl.style.bottom = (vh - rect.top + 6) + 'px';
            menuEl.classList.add('ss-flip-up');
        } else {
            var h2 = Math.min(maxH, Math.max(120, spaceBelow));
            menuEl.style.maxHeight = h2 + 'px';
            menuEl.style.bottom = 'auto';
            menuEl.style.top = (rect.bottom + 6) + 'px';
            menuEl.classList.remove('ss-flip-up');
        }
    }

    document.addEventListener('pointerdown', function (e) {
        if (!activeInstance) return;
        if (activeInstance.contains(e.target)) return;
        closeActive();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && activeInstance) {
            var inst = activeInstance;
            closeActive();
            inst.focusTrigger();
        }
    });

    window.addEventListener('resize', function () {
        if (activeInstance) activeInstance.reposition();
    }, { passive: true });

    window.addEventListener('scroll', function (e) {
        if (!activeInstance) return;
        if (activeInstance.menuEl && activeInstance.menuEl.contains(e.target)) return;
        activeInstance.reposition();
    }, { passive: true, capture: true });

    /* ======================================================================
       PART 1: Enhance Every Native <select> into Dynamic BHU-Themed Dropdown
       ====================================================================== */
    function statusDotClass(val) {
        var v = (val || '').toLowerCase();
        if (v === 'pending') return 'ss-dot-pending';
        if (v === 'accepted' || v === 'confirmed') return 'ss-dot-success';
        if (v === 'rejected') return 'ss-dot-danger';
        return '';
    }

    function enhanceSelect(selectEl) {
        if (!selectEl || selectEl.dataset.ssEnhanced === '1') return;
        selectEl.dataset.ssEnhanced = '1';

        var isCompact = Boolean(selectEl.closest('table'));
        var isStatus = selectEl.name === 'status';

        var wrap = document.createElement('div');
        wrap.className = 'ss-wrap' + (isCompact ? ' ss-compact' : '');
        selectEl.parentNode.insertBefore(wrap, selectEl);
        wrap.appendChild(selectEl);

        selectEl.classList.add('ss-native-hidden');
        selectEl.tabIndex = -1;
        selectEl.setAttribute('aria-hidden', 'true');

        var trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'ss-trigger' + (isCompact ? ' ss-trigger-compact' : '');
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        var labelSpan = document.createElement('span');
        labelSpan.className = 'ss-trigger-text';
        var arrow = document.createElement('span');
        arrow.className = 'material-symbols-rounded ss-chevron';
        arrow.setAttribute('aria-hidden', 'true');
        arrow.textContent = 'expand_more';

        trigger.appendChild(labelSpan);
        trigger.appendChild(arrow);
        wrap.appendChild(trigger);

        var menu = document.createElement('div');
        menu.className = 'ss-menu' + (isCompact ? ' ss-menu-compact' : '');
        menu.setAttribute('role', 'listbox');

        var isOpen = false;
        var activeIdx = -1;
        var optionNodes = [];

        function getOptions() {
            return Array.prototype.slice.call(selectEl.options);
        }

        function syncLabel() {
            var opts = getOptions();
            var sel = opts[selectEl.selectedIndex] || opts[0];
            var val = sel ? sel.value : '';
            var text = sel ? sel.textContent.trim() : 'Select';
            var isPlaceholder = val === '';

            if (isStatus && statusDotClass(val)) {
                labelSpan.innerHTML = '<span class="ss-status-dot ' + statusDotClass(val) + '"></span>' + escapeHtml(text);
            } else {
                labelSpan.textContent = text;
            }
            trigger.classList.toggle('is-placeholder', isPlaceholder);
            if (!isCompact) {
                trigger.classList.toggle('is-valid', !isPlaceholder);
            }
        }

        function renderMenu() {
            menu.innerHTML = '';
            optionNodes = [];
            var opts = getOptions();
            opts.forEach(function (opt, idx) {
                if (opt.value === '' && opt.textContent.trim().toLowerCase() === 'select') {
                    return; // Skip empty placeholder option in menu
                }
                var item = document.createElement('button');
                item.type = 'button';
                item.className = 'ss-option';
                item.setAttribute('role', 'option');
                item.dataset.value = opt.value;
                var selected = (opt.value === selectEl.value);
                if (selected) {
                    item.classList.add('is-selected');
                    item.setAttribute('aria-selected', 'true');
                }
                var dotHtml = (isStatus && statusDotClass(opt.value))
                    ? '<span class="ss-status-dot ' + statusDotClass(opt.value) + '"></span>'
                    : '';
                item.innerHTML =
                    '<span class="ss-option-label">' + dotHtml + escapeHtml(opt.textContent.trim()) + '</span>' +
                    '<span class="material-symbols-rounded ss-check" aria-hidden="true">check</span>';

                item.addEventListener('click', function () {
                    chooseOption(opt.value);
                });
                menu.appendChild(item);
                optionNodes.push(item);
            });
        }

        function highlightIdx(idx) {
            optionNodes.forEach(function (n, i) {
                n.classList.toggle('is-active', i === idx);
            });
            activeIdx = idx;
            if (optionNodes[idx]) {
                optionNodes[idx].scrollIntoView({ block: 'nearest' });
            }
        }

        function chooseOption(val) {
            var changed = (selectEl.value !== val);
            selectEl.value = val;
            syncLabel();
            closeMenu();
            trigger.focus();
            if (changed) {
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        function openMenu() {
            if (isOpen) return;
            closeActive();
            renderMenu();
            document.body.appendChild(menu);
            positionMenu(trigger, menu, isCompact ? 148 : 0);
            requestAnimationFrame(function () {
                menu.classList.add('open');
            });
            isOpen = true;
            trigger.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            activeInstance = instance;

            var selIdx = optionNodes.findIndex(function (n) { return n.classList.contains('is-selected'); });
            highlightIdx(selIdx >= 0 ? selIdx : 0);
        }

        function closeMenu() {
            if (!isOpen) return;
            isOpen = false;
            menu.classList.remove('open');
            trigger.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
            if (menu.parentNode) menu.parentNode.removeChild(menu);
            if (activeInstance === instance) activeInstance = null;
        }

        var instance = {
            menuEl: menu,
            close: closeMenu,
            focusTrigger: function () { trigger.focus(); },
            contains: function (target) { return wrap.contains(target) || menu.contains(target); },
            reposition: function () { if (isOpen) positionMenu(trigger, menu, isCompact ? 148 : 0); }
        };

        trigger.addEventListener('click', function () {
            if (isOpen) closeMenu();
            else openMenu();
        });

        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!isOpen) { openMenu(); return; }
                var next = e.key === 'ArrowDown'
                    ? (activeIdx + 1) % optionNodes.length
                    : (activeIdx - 1 + optionNodes.length) % optionNodes.length;
                highlightIdx(next);
            } else if (e.key === 'Enter' || e.key === ' ') {
                if (isOpen && activeIdx >= 0 && optionNodes[activeIdx]) {
                    e.preventDefault();
                    chooseOption(optionNodes[activeIdx].dataset.value);
                }
            }
        });

        // If native validation triggers on hidden select, highlight custom trigger
        selectEl.addEventListener('invalid', function () {
            trigger.classList.add('is-invalid');
            trigger.focus();
            setTimeout(function () { trigger.classList.remove('is-invalid'); }, 2500);
        });

        selectEl.addEventListener('change', syncLabel);

        if (selectEl.form) {
            selectEl.form.addEventListener('reset', function () {
                setTimeout(syncLabel, 0);
            });
        }

        // Link associated <label for="..."> to trigger button
        if (selectEl.id) {
            var lbl = document.querySelector('label[for="' + CSS.escape(selectEl.id) + '"]');
            if (lbl) {
                lbl.addEventListener('click', function (e) {
                    e.preventDefault();
                    trigger.focus();
                    openMenu();
                });
            }
        }

        syncLabel();
    }

    /* ======================================================================
       PART 2: Dynamic Searchable Combobox (Country, Designation, Department,
               Institute, State, City) + "Other" Dynamic Text Input
       ====================================================================== */
    var comboboxRegistry = {};

    function initCombobox(boxEl) {
        if (!boxEl || boxEl.dataset.ssComboReady === '1') return;
        boxEl.dataset.ssComboReady = '1';

        var type = boxEl.getAttribute('data-combobox') || '';
        var fieldName = boxEl.getAttribute('data-name') || '';
        var fieldId = boxEl.getAttribute('data-id') || '';
        var placeholder = boxEl.getAttribute('data-placeholder') || 'Click to select or type to search...';
        var allowOther = boxEl.getAttribute('data-allow-other') === 'true';
        var otherLabel = boxEl.getAttribute('data-other-label') || 'Other';
        var otherPlaceholder = boxEl.getAttribute('data-other-placeholder') || ('Enter your ' + type);
        var isRequired = boxEl.getAttribute('data-required') === 'true';
        var strictMatch = !allowOther;

        // Hidden input that carries the actual submitted value
        var hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        if (fieldName) hiddenInput.name = fieldName;
        if (fieldId) hiddenInput.id = fieldId;
        boxEl.appendChild(hiddenInput);

        // Input wrapper with search input + clear button + chevron
        var inputWrap = document.createElement('div');
        inputWrap.className = 'ss-combo-input-wrap';

        var searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'ss-combo-input';
        searchInput.id = (fieldId || type) + '_search';
        searchInput.placeholder = placeholder;
        searchInput.autocomplete = 'off';
        searchInput.setAttribute('autocorrect', 'off');
        searchInput.setAttribute('spellcheck', 'false');
        searchInput.setAttribute('role', 'combobox');
        searchInput.setAttribute('aria-autocomplete', 'list');
        searchInput.setAttribute('aria-expanded', 'false');
        if (isRequired) searchInput.required = true;

        var clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'ss-combo-clear hidden';
        clearBtn.title = 'Clear selection';
        clearBtn.setAttribute('aria-label', 'Clear selection');
        clearBtn.innerHTML = '<span class="material-symbols-rounded" aria-hidden="true">close</span>';

        var arrowBtn = document.createElement('button');
        arrowBtn.type = 'button';
        arrowBtn.className = 'ss-combo-arrow';
        arrowBtn.tabIndex = -1;
        arrowBtn.setAttribute('aria-label', 'Toggle options');
        arrowBtn.innerHTML = '<span class="material-symbols-rounded ss-chevron" aria-hidden="true">expand_more</span>';

        inputWrap.appendChild(searchInput);
        inputWrap.appendChild(clearBtn);
        inputWrap.appendChild(arrowBtn);
        boxEl.appendChild(inputWrap);

        // "Other" dynamic box (shown when user picks "Other")
        var otherWrap = null;
        var otherInput = null;
        if (allowOther) {
            otherWrap = document.createElement('div');
            otherWrap.className = 'ss-other-box';
            otherWrap.style.display = 'none';

            var oLabel = document.createElement('label');
            oLabel.setAttribute('for', (fieldId || type) + '_other');
            oLabel.innerHTML = escapeHtml(otherLabel) + (isRequired ? ' <span class="req">*</span>' : '');

            otherInput = document.createElement('input');
            otherInput.type = 'text';
            otherInput.id = (fieldId || type) + '_other';
            otherInput.placeholder = otherPlaceholder;
            otherInput.autocomplete = 'off';

            otherWrap.appendChild(oLabel);
            otherWrap.appendChild(otherInput);
            boxEl.appendChild(otherWrap);

            otherInput.addEventListener('input', function () {
                var val = otherInput.value.trim();
                hiddenInput.value = val;
                otherInput.classList.toggle('is-valid', val.length >= 2);
                searchInput.classList.toggle('is-valid', val.length >= 2);
                hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }

        // Link label[for="<fieldId>"] to searchInput
        if (fieldId) {
            var parentLbl = document.querySelector('label[for="' + CSS.escape(fieldId) + '"]');
            if (parentLbl) parentLbl.setAttribute('for', searchInput.id);
        }

        var menu = document.createElement('div');
        menu.className = 'ss-menu ss-combo-menu';
        menu.setAttribute('role', 'listbox');

        var isOpen = false;
        var activeIdx = -1;
        var optionNodes = [];
        var selectedMode = ''; // '' | 'option' | 'other'
        var selectedValue = '';

        function getItemList() {
            var base = DATASETS[type] || [];
            // For city, prioritize cities belonging to the currently selected state
            if (type === 'city' && comboboxRegistry.state) {
                var st = comboboxRegistry.state.getValue();
                if (st && CITIES_BY_STATE[st]) {
                    var priority = CITIES_BY_STATE[st];
                    var pMap = {};
                    priority.forEach(function (c) { pMap[c] = true; });
                    return priority.concat(base.filter(function (c) { return !pMap[c]; }));
                }
            }
            return base;
        }

        function filterItems(query) {
            var list = getItemList();
            var q = (query || '').trim().toLowerCase();
            if (!q) return list;
            var starts = [];
            var contains = [];
            for (var i = 0; i < list.length; i++) {
                var item = list[i];
                var pos = item.toLowerCase().indexOf(q);
                if (pos === 0) starts.push(item);
                else if (pos > 0) contains.push(item);
            }
            return starts.concat(contains);
        }

        function renderOptions(query) {
            menu.innerHTML = '';
            optionNodes = [];
            var q = (query || '').trim();
            var matches = filterItems(q);

            if (matches.length === 0) {
                var empty = document.createElement('div');
                empty.className = 'ss-empty';
                empty.textContent = allowOther
                    ? 'No matching option found — select "Other" below to type your own.'
                    : 'No matching country found.';
                menu.appendChild(empty);
            } else {
                matches.forEach(function (itemText) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'ss-option';
                    btn.setAttribute('role', 'option');
                    btn.dataset.value = itemText;
                    if (selectedMode === 'option' && selectedValue === itemText) {
                        btn.classList.add('is-selected');
                    }
                    btn.innerHTML =
                        '<span class="ss-option-label">' + highlightMatch(itemText, q) + '</span>' +
                        '<span class="material-symbols-rounded ss-check" aria-hidden="true">check</span>';
                    btn.addEventListener('click', function () {
                        selectRegular(itemText);
                    });
                    menu.appendChild(btn);
                    optionNodes.push(btn);
                });
            }

            if (allowOther) {
                var otherBtn = document.createElement('button');
                otherBtn.type = 'button';
                otherBtn.className = 'ss-option ss-option-other' + (selectedMode === 'other' ? ' is-selected' : '');
                otherBtn.setAttribute('role', 'option');
                otherBtn.dataset.value = '__OTHER__';
                otherBtn.innerHTML =
                    '<span class="ss-option-label"><span class="material-symbols-rounded ss-other-ico" aria-hidden="true">edit_note</span> Other (Type manually)</span>' +
                    '<span class="material-symbols-rounded ss-check" aria-hidden="true">check</span>';
                otherBtn.addEventListener('click', function () {
                    selectOther(q);
                });
                menu.appendChild(otherBtn);
                optionNodes.push(otherBtn);
            }

            activeIdx = optionNodes.length > 0 ? 0 : -1;
            highlightIdx(activeIdx);
        }

        function highlightIdx(idx) {
            optionNodes.forEach(function (n, i) {
                n.classList.toggle('is-active', i === idx);
            });
            activeIdx = idx;
            if (optionNodes[idx]) {
                optionNodes[idx].scrollIntoView({ block: 'nearest' });
            }
        }

        function updateClearBtn() {
            var hasText = searchInput.value.trim().length > 0 || (otherInput && otherInput.value.trim().length > 0);
            clearBtn.classList.toggle('hidden', !hasText);
        }

        function selectRegular(val) {
            selectedMode = 'option';
            selectedValue = val;
            searchInput.value = val;
            hiddenInput.value = val;
            searchInput.classList.add('is-valid');
            searchInput.setCustomValidity('');
            if (otherWrap && otherInput) {
                otherWrap.style.display = 'none';
                otherInput.required = false;
                otherInput.value = '';
                otherInput.classList.remove('is-valid');
            }
            updateClearBtn();
            closeMenu();
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function selectOther(prefill) {
            selectedMode = 'other';
            selectedValue = 'Other';
            searchInput.value = 'Other';
            searchInput.setCustomValidity('');
            if (otherWrap && otherInput) {
                otherWrap.style.display = 'flex';
                if (isRequired) otherInput.required = true;
                if (prefill && prefill.toLowerCase() !== 'other' && !otherInput.value) {
                    otherInput.value = prefill;
                }
                var v = otherInput.value.trim();
                hiddenInput.value = v;
                otherInput.classList.toggle('is-valid', v.length >= 2);
                searchInput.classList.toggle('is-valid', v.length >= 2);
            }
            updateClearBtn();
            closeMenu();
            if (otherInput) {
                setTimeout(function () { otherInput.focus(); }, 30);
            }
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function clearAll() {
            selectedMode = '';
            selectedValue = '';
            searchInput.value = '';
            hiddenInput.value = '';
            searchInput.classList.remove('is-valid');
            searchInput.setCustomValidity('');
            if (otherWrap && otherInput) {
                otherWrap.style.display = 'none';
                otherInput.required = false;
                otherInput.value = '';
                otherInput.classList.remove('is-valid');
            }
            updateClearBtn();
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function openMenu(showFullList) {
            if (activeInstance && activeInstance !== instance) closeActive();
            var query = showFullList ? '' : searchInput.value;
            renderOptions(query);
            if (!menu.parentNode) document.body.appendChild(menu);
            positionMenu(inputWrap, menu, 0);
            requestAnimationFrame(function () {
                menu.classList.add('open');
            });
            isOpen = true;
            inputWrap.classList.add('is-open');
            searchInput.setAttribute('aria-expanded', 'true');
            activeInstance = instance;
        }

        function closeMenu() {
            if (!isOpen) return;
            isOpen = false;
            menu.classList.remove('open');
            inputWrap.classList.remove('is-open');
            searchInput.setAttribute('aria-expanded', 'false');
            if (menu.parentNode) menu.parentNode.removeChild(menu);
            if (activeInstance === instance) activeInstance = null;

            // Finalize typed value on close
            var typed = searchInput.value.trim();
            if (selectedMode === 'other') return;
            if (!typed) {
                hiddenInput.value = '';
                searchInput.classList.remove('is-valid');
                searchInput.setCustomValidity('');
                return;
            }
            // Check exact match (case-insensitive)
            var list = getItemList();
            var exact = list.find(function (item) { return item.toLowerCase() === typed.toLowerCase(); });
            if (exact) {
                selectedMode = 'option';
                selectedValue = exact;
                searchInput.value = exact;
                hiddenInput.value = exact;
                searchInput.classList.add('is-valid');
                searchInput.setCustomValidity('');
                hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
            } else if (strictMatch) {
                // Country must be selected from the valid countries list
                hiddenInput.value = '';
                searchInput.classList.remove('is-valid');
                searchInput.setCustomValidity('Please select a valid country from the list.');
            } else {
                // Allow typed custom value seamlessly or encourage Other
                hiddenInput.value = typed;
                searchInput.classList.toggle('is-valid', typed.length >= 2);
                searchInput.setCustomValidity('');
                hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        var instance = {
            menuEl: menu,
            close: closeMenu,
            focusTrigger: function () { searchInput.focus(); },
            contains: function (target) { return boxEl.contains(target) || menu.contains(target); },
            reposition: function () { if (isOpen) positionMenu(inputWrap, menu, 0); },
            getValue: function () { return hiddenInput.value; },
            reset: clearAll
        };

        if (type) comboboxRegistry[type] = instance;

        // Open full list on click / focus
        searchInput.addEventListener('focus', function () {
            openMenu(selectedMode === 'option' || selectedMode === 'other');
        });
        searchInput.addEventListener('click', function () {
            if (!isOpen) openMenu(selectedMode === 'option' || selectedMode === 'other');
        });
        arrowBtn.addEventListener('click', function () {
            if (isOpen) closeMenu();
            else {
                searchInput.focus();
                openMenu(true);
            }
        });

        // Letter-by-letter live filtering
        searchInput.addEventListener('input', function () {
            selectedMode = '';
            selectedValue = '';
            searchInput.setCustomValidity('');
            searchInput.classList.remove('is-valid');
            if (otherWrap && otherInput) {
                otherWrap.style.display = 'none';
                otherInput.required = false;
            }
            hiddenInput.value = allowOther ? searchInput.value.trim() : '';
            updateClearBtn();
            openMenu(false);
        });

        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!isOpen) { openMenu(false); return; }
                if (!optionNodes.length) return;
                var next = e.key === 'ArrowDown'
                    ? (activeIdx + 1) % optionNodes.length
                    : (activeIdx - 1 + optionNodes.length) % optionNodes.length;
                highlightIdx(next);
            } else if (e.key === 'Enter' && isOpen) {
                e.preventDefault();
                if (activeIdx >= 0 && optionNodes[activeIdx]) {
                    var v = optionNodes[activeIdx].dataset.value;
                    if (v === '__OTHER__') selectOther(searchInput.value.trim());
                    else selectRegular(v);
                }
            }
        });

        clearBtn.addEventListener('click', function () {
            clearAll();
            searchInput.focus();
            openMenu(true);
        });

        var form = boxEl.closest('form');
        if (form) {
            form.addEventListener('reset', function () {
                setTimeout(clearAll, 0);
            });
            form.addEventListener('submit', function () {
                if (selectedMode === 'other' && otherInput) {
                    hiddenInput.value = otherInput.value.trim();
                } else if (!hiddenInput.value && searchInput.value.trim()) {
                    var typed = searchInput.value.trim();
                    var exact = getItemList().find(function (item) { return item.toLowerCase() === typed.toLowerCase(); });
                    if (exact) {
                        hiddenInput.value = exact;
                        searchInput.setCustomValidity('');
                    } else if (!strictMatch) {
                        hiddenInput.value = typed;
                    }
                }
            }, true);
        }
    }

    /* ======================================================================
       PART 3: Compose Structured Postal Address Parts into hidden name="address"
       ====================================================================== */
    function initAddressComposer() {
        var hiddenAddr = document.getElementById('address');
        var streetEl = document.getElementById('addr_street');
        var cityHidden = document.getElementById('addr_city');
        var stateHidden = document.getElementById('addr_state');
        var pinEl = document.getElementById('addr_pin');
        if (!hiddenAddr || !streetEl) return;

        function composeAddress() {
            var street = (streetEl.value || '').trim();
            var city   = cityHidden ? (cityHidden.value || '').trim() : '';
            var state  = stateHidden ? (stateHidden.value || '').trim() : '';
            var pin    = pinEl ? (pinEl.value || '').trim() : '';

            streetEl.classList.toggle('is-valid', street.length >= 3);
            if (pinEl) pinEl.classList.toggle('is-valid', pin.length >= 4);

            var parts = [];
            if (street) parts.push(street);
            if (city) parts.push(city);
            if (state && pin) parts.push(state + ' - ' + pin);
            else if (state) parts.push(state);
            else if (pin) parts.push('PIN: ' + pin);

            hiddenAddr.value = parts.join(', ');
        }

        [streetEl, pinEl].forEach(function (el) {
            if (el) el.addEventListener('input', composeAddress);
        });
        [cityHidden, stateHidden].forEach(function (el) {
            if (el) el.addEventListener('change', composeAddress);
        });

        var form = hiddenAddr.closest('form');
        if (form) {
            form.addEventListener('submit', composeAddress, true);
            form.addEventListener('reset', function () {
                setTimeout(function () {
                    hiddenAddr.value = '';
                    streetEl.classList.remove('is-valid');
                    if (pinEl) pinEl.classList.remove('is-valid');
                }, 0);
            });
        }
    }

    /* ---------- Boot on DOMContentLoaded ---------- */
    function boot() {
        document.querySelectorAll('[data-combobox]').forEach(initCombobox);
        document.querySelectorAll('select').forEach(enhanceSelect);
        initAddressComposer();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
