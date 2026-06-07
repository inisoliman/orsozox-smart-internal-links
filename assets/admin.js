(function () {
    var backgroundLabels = {
        idle: 'لم يبدأ',
        running: 'يعمل في الخلفية',
        paused: 'متوقف مؤقتا',
        completed: 'اكتمل',
        failed: 'فشل'
    };

    function toggleChecks(trigger) {
        var target = trigger.getAttribute('data-osl-select');

        if (!target) {
            return;
        }

        document.querySelectorAll(target).forEach(function (item) {
            item.checked = trigger.checked;
        });
    }

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-osl-select]')) {
            toggleChecks(event.target);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!event.target || ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(event.target.tagName) !== -1) {
            return;
        }

        if (event.key === '/' && document.querySelector('.osl-search-input')) {
            event.preventDefault();
            document.querySelector('.osl-search-input').focus();
        }
    });

    document.addEventListener('submit', function (event) {
        if (event.target.matches('#osl-auto-full-scan-form')) {
            event.preventDefault();
            runFullScan(event.target);
            return;
        }

        if (event.target.matches('.osl-loading-form')) {
            event.target.classList.add('is-loading');
        }
    });

    function checkedValues(form, name) {
        return Array.prototype.slice.call(form.querySelectorAll('[name="' + name + '"]:checked')).map(function (input) {
            return input.value;
        });
    }

    function selectedValues(form, name) {
        return Array.prototype.slice.call(form.querySelectorAll('[name="' + name + '"] option:checked')).map(function (option) {
            return option.value;
        });
    }

    function runFullScan(form) {
        var progress = document.getElementById('osl-full-scan-progress');
        var title = document.getElementById('osl-full-scan-title');
        var percent = document.getElementById('osl-full-scan-percent');
        var bar = document.getElementById('osl-full-scan-bar');
        var status = document.getElementById('osl-full-scan-status');
        var button = form.querySelector('button[type="submit"]');
        var pageInput = form.querySelector('[name="osl_full_scan_start_page"]');
        var batchInput = form.querySelector('[name="osl_index_batch_size"]');
        var page = parseInt(pageInput.value || '1', 10);
        var totalSent = 0;

        progress.hidden = false;
        title.textContent = 'جاري المسح الكامل...';
        percent.textContent = '0%';
        bar.style.width = '0%';
        status.textContent = 'بدأ إرسال الدفعات إلى Laravel.';
        button.disabled = true;
        button.textContent = 'جاري المسح...';

        function step() {
            var body = new URLSearchParams();
            body.append('action', 'osl_full_scan_step');
            body.append('nonce', OSL_ADMIN.nonce);
            body.append('scan_page', String(page));
            body.append('batch_size', String(batchInput.value || '10'));

            checkedValues(form, 'osl_index_post_types[]').forEach(function (value) {
                body.append('post_types[]', value);
            });

            selectedValues(form, 'osl_index_categories[]').forEach(function (value) {
                body.append('categories[]', value);
            });

            fetch(OSL_ADMIN.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
                body: body.toString()
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (json) {
                    if (!json.success) {
                        throw new Error((json.data && json.data.message) || 'فشل المسح.');
                    }

                    totalSent += parseInt(json.data.sent_items || 0, 10);

                    var totalPages = Math.max(1, parseInt(json.data.total_pages || 1, 10));
                    var currentPage = Math.max(1, parseInt(json.data.page || page, 10));
                    var value = Math.min(100, Math.round((currentPage / totalPages) * 100));

                    percent.textContent = value + '%';
                    bar.style.width = value + '%';
                    status.textContent = 'تم إرسال ' + totalSent + ' عنصر. الصفحة ' + currentPage + ' من ' + totalPages + '.';

                    if (json.data.complete) {
                        title.textContent = 'اكتمل إرسال الفهرسة';
                        percent.textContent = '100%';
                        bar.style.width = '100%';
                        status.textContent += ' سيكمل cron معالجة الطابور تلقائيا كل 5 دقائق.';
                        button.disabled = false;
                        button.textContent = 'بدء المسح التفاعلي';
                        pageInput.value = json.data.next_page;
                        return;
                    }

                    page = parseInt(json.data.next_page || (page + 1), 10);
                    pageInput.value = page;
                    window.setTimeout(step, 900);
                })
                .catch(function (error) {
                    title.textContent = 'توقف المسح';
                    status.textContent = error.message;
                    button.disabled = false;
                    button.textContent = 'استكمال المسح التفاعلي';
                });
        }

        step();
    }

    function updateBackgroundScan(state) {
        var status = document.getElementById('osl-background-scan-status');
        var title = document.getElementById('osl-background-scan-title');
        var percent = document.getElementById('osl-background-scan-percent');
        var bar = document.getElementById('osl-background-scan-bar');
        var details = document.getElementById('osl-background-scan-details');

        if (!status || !title || !percent || !bar || !details) {
            return;
        }

        var label = backgroundLabels[state.status] || state.status || 'غير معروف';
        var value = Math.max(0, Math.min(100, parseInt(state.progress_percent || 0, 10)));

        status.textContent = label;
        title.textContent = label;
        percent.textContent = value + '%';
        bar.style.width = value + '%';
        details.textContent = 'تم إرسال ' + (state.sent_items || 0) + ' عنصر داخل ' + (state.sent_batches || 0) + ' دفعة. الصفحة الحالية: ' + (state.current_page || 1) + ' من ' + (state.total_pages || 0) + '.';

        if (state.last_error) {
            details.textContent += ' آخر خطأ: ' + state.last_error;
        }
    }

    function pollBackgroundScan() {
        if (!document.querySelector('[data-osl-background-scan]') || typeof OSL_ADMIN === 'undefined') {
            return;
        }

        var body = new URLSearchParams();
        body.append('action', 'osl_background_scan_status');
        body.append('nonce', OSL_ADMIN.nonce);

        fetch(OSL_ADMIN.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
            body: body.toString()
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (json) {
                if (json.success) {
                    updateBackgroundScan(json.data || {});
                }
            })
            .catch(function () {});

        window.setTimeout(pollBackgroundScan, 15000);
    }

    pollBackgroundScan();
}());
