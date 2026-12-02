(function (window, $) {
    'use strict';

    function escapeRegex(value) {
        return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function cellText(html) {
        return $('<div>').html(html).text().replace(/\s+/g, ' ').trim();
    }

    window.initPartilotTable = function (options) {
        var tableSelector = options.table || '#example2';
        var $table = $(tableSelector);
        if (!$table.length || !$.fn.DataTable) {
            return null;
        }

        var pageLength = options.pageLength || 30;
        var $card = $table.closest('.pl-list-card');
        var $footer = $card.find('.pl-table-footer');
        var activeColFilters = {};
        var $openPopover = null;
        var openColIdx = null;

        function closePopover() {
            if ($openPopover) {
                $openPopover.remove();
                $openPopover = null;
                openColIdx = null;
            }
        }

        function applyColumnFilter(dt, colIdx, selectedValues, totalUniqueCount) {
            var $th = $(dt.column(colIdx).header());
            var $btn = $th.find('.pl-col-filter-btn');

            if (!selectedValues || selectedValues.length === totalUniqueCount) {
                delete activeColFilters[colIdx];
                $btn.removeClass('is-filtered');
                dt.column(colIdx).search('', false, false).draw();
                return;
            }

            activeColFilters[colIdx] = selectedValues;
            $btn.addClass('is-filtered');

            if (selectedValues.length === 0) {
                dt.column(colIdx).search('^__PL_NO_MATCH__$', true, false).draw();
                return;
            }

            var hasEmpty = selectedValues.indexOf('') !== -1;
            var nonEmpty = selectedValues.filter(function (v) { return v !== ''; }).map(escapeRegex);
            var parts = [];
            if (nonEmpty.length > 0) {
                parts.push('(' + nonEmpty.join('|') + ')');
            }
            if (hasEmpty) {
                parts.push('');
            }
            var pattern = '^(' + parts.join('|') + ')$';
            dt.column(colIdx).search(pattern, true, false).draw();
        }

        function openFilterPopover(dt, colIdx, $anchorBtn) {
            if ($openPopover && openColIdx === colIdx) {
                closePopover();
                return;
            }
            closePopover();

            var seen = {};
            var values = [];
            dt.column(colIdx).data().each(function (val) {
                var text = cellText(val);
                if (!seen[text]) {
                    seen[text] = true;
                    values.push(text);
                }
            });

            values.sort(function (a, b) {
                if (a === '') return 1;
                if (b === '') return -1;
                return a.localeCompare(b, 'es', { sensitivity: 'base', numeric: true });
            });

            var currentSelected = activeColFilters[colIdx] ? activeColFilters[colIdx].slice() : values.slice();

            var $popover = $('<div class="pl-excel-popover" role="dialog" aria-label="Filtrar columna"></div>');
            var $searchWrap = $('<div class="pl-excel-popover__search"><i class="ri-search-line"></i><input type="search" class="form-control" placeholder="Buscar..."></div>');
            var $selectAllRow = $('<label class="pl-excel-popover__item pl-excel-popover__all"><input type="checkbox" class="form-check-input"> <span>(Seleccionar todo)</span></label>');
            var $list = $('<div class="pl-excel-popover__list"></div>');
            var $actions = $('<div class="pl-excel-popover__actions"><button type="button" class="btn btn-sm btn-light pl-excel-clear">Limpiar</button><button type="button" class="btn btn-sm btn-dark pl-excel-apply">Aplicar</button></div>');

            function syncSelectAll() {
                var $visibleChecks = $list.find('.pl-excel-popover__item:not(.d-none) input[type="checkbox"]');
                var allChecked = $visibleChecks.length > 0 && $visibleChecks.filter(':checked').length === $visibleChecks.length;
                $selectAllRow.find('input').prop('checked', allChecked);
            }

            values.forEach(function (val) {
                var label = val === '' ? '(Vacío)' : val;
                var isChecked = currentSelected.indexOf(val) !== -1;
                var $item = $('<label class="pl-excel-popover__item"></label>');
                var $cb = $('<input type="checkbox" class="form-check-input">').val(val).prop('checked', isChecked);
                $cb.on('change', syncSelectAll);
                $item.append($cb).append($('<span>').text(label));
                $list.append($item);
            });

            syncSelectAll();

            $selectAllRow.find('input').on('change', function () {
                var checked = this.checked;
                $list.find('.pl-excel-popover__item:not(.d-none) input[type="checkbox"]').prop('checked', checked);
            });

            $searchWrap.find('input').on('input', function () {
                var q = $(this).val().toLowerCase().trim();
                $list.find('.pl-excel-popover__item').each(function () {
                    var txt = $(this).find('span').text().toLowerCase();
                    $(this).toggleClass('d-none', q !== '' && txt.indexOf(q) === -1);
                });
                syncSelectAll();
            });

            $actions.find('.pl-excel-clear').on('click', function () {
                applyColumnFilter(dt, colIdx, null, values.length);
                closePopover();
            });

            $actions.find('.pl-excel-apply').on('click', function () {
                var chosen = [];
                $list.find('.pl-excel-popover__item:not(.d-none) input[type="checkbox"]:checked').each(function () {
                    chosen.push($(this).val());
                });
                applyColumnFilter(dt, colIdx, chosen, values.length);
                closePopover();
            });

            $popover.on('click', function (e) {
                e.stopPropagation();
            });

            $popover.append($searchWrap, $selectAllRow, $list, $actions);
            $('body').append($popover);

            var rect = $anchorBtn[0].getBoundingClientRect();
            var popW = $popover.outerWidth();
            var left = Math.min(window.innerWidth - popW - 12, Math.max(12, rect.left));
            var top = rect.bottom + 6;
            if (top + $popover.outerHeight() > window.innerHeight - 12) {
                top = Math.max(12, rect.top - $popover.outerHeight() - 6);
            }
            $popover.css({ top: top + 'px', left: left + 'px' });

            $openPopover = $popover;
            openColIdx = colIdx;
            $searchWrap.find('input').trigger('focus');
        }

        var dt = $table.DataTable({
            dom: 'rt',
            pageLength: pageLength,
            order: [],
            ordering: true,
            autoWidth: false,
            language: {
                emptyTable: 'No hay registros disponibles',
                zeroRecords: 'No se encontraron coincidencias'
            },
            columnDefs: [
                { targets: 'no-sort', orderable: false }
            ],
            initComplete: function () {
                var api = this.api();

                // Inject Excel-style filter button on every sortable/filterable column header
                api.columns().every(function (colIdx) {
                    var $th = $(api.column(colIdx).header());
                    if ($th.hasClass('no-sort') || $th.hasClass('no-filter')) {
                        return;
                    }
                    if ($th.find('.pl-col-filter-btn').length) {
                        return;
                    }

                    var $btn = $('<button type="button" class="pl-col-filter-btn" title="Filtrar columna" aria-label="Filtrar columna"><i class="ri-filter-3-line"></i></button>');
                    $btn.on('click', function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        openFilterPopover(api, colIdx, $btn);
                    });
                    $th.append($btn);
                });

                // Populate top toolbar select filters from column data
                $card.find('select[data-pl-filter-col]').each(function () {
                    var $select = $(this);
                    var colIdx = parseInt($select.attr('data-pl-filter-col'), 10);
                    if (isNaN(colIdx)) return;

                    var placeholder = $select.attr('data-placeholder') || 'Todos';
                    var seen = {};
                    var values = [];

                    api.column(colIdx).data().each(function (val) {
                        var text = cellText(val);
                        if (text && !seen[text]) {
                            seen[text] = true;
                            values.push(text);
                        }
                    });

                    values.sort(function (a, b) {
                        return a.localeCompare(b, 'es', { sensitivity: 'base' });
                    });

                    $select.empty().append($('<option>', { value: '', text: placeholder }));
                    values.forEach(function (v) {
                        $select.append($('<option>', { value: v, text: v }));
                    });

                    $select.off('change.pl').on('change.pl', function () {
                        var selected = $(this).val();
                        if (selected) {
                            api.column(colIdx).search('^' + escapeRegex(selected) + '$', true, false).draw();
                        } else {
                            api.column(colIdx).search('', false, false).draw();
                        }
                    });
                });
            }
        });

        $(document).off('click.plExcelFilter').on('click.plExcelFilter', function () {
            closePopover();
        });

        $(document).off('keydown.plExcelFilter').on('keydown.plExcelFilter', function (e) {
            if (e.key === 'Escape') {
                closePopover();
            }
        });

        // Global search input
        $card.find('input[data-pl-search]').off('input.pl keyup.pl').on('input.pl keyup.pl', function () {
            dt.search(this.value).draw();
        });

        function syncSelectionUI() {
            var $all = $table.find('tbody .pl-row-check');
            var $checked = $all.filter(':checked');
            var allChecked = $all.length > 0 && $checked.length === $all.length;
            $table.find('thead .pl-check-all').prop('checked', allChecked);
            $card.find('.pl-bulk-delete-btn').toggleClass('d-none', $checked.length === 0);
        }

        // Master checkbox
        $table.find('thead .pl-check-all').off('change.pl').on('change.pl', function () {
            var checked = this.checked;
            $table.find('tbody .pl-row-check').prop('checked', checked);
            syncSelectionUI();
        });

        // Sync master checkbox and bulk delete button when individual rows change
        $table.on('change', 'tbody .pl-row-check', syncSelectionUI);

        // Bulk delete button
        $card.find('.pl-bulk-delete-btn').off('click.pl').on('click.pl', function () {
            var ids = [];
            var items = [];
            $table.find('tbody .pl-row-check:checked').each(function () {
                var id = $(this).val();
                var $tr = $(this).closest('tr');
                var label = $tr.find('td').eq(2).text().trim() || ('#' + id);
                ids.push(id);
                items.push({ id: id, name: label });
            });
            if (!ids.length) return;

            if (typeof options.onBulkDelete === 'function') {
                options.onBulkDelete(items);
                return;
            }
            if (!options.bulkDeleteType) return;

            $('#delete-warning').addClass('d-none');
            $('#delete-message').text('');
            $('#delete-item-name').text(ids.length + (ids.length === 1 ? ' elemento seleccionado' : ' elementos seleccionados'));
            $('#confirm-delete').data('ids', ids).data('type', options.bulkDeleteType).removeData('id');
            $('#delete-modal').modal('show');
        });

        // Handle bulk delete confirmation when #confirm-delete has data('ids')
        $(document).off('click.plBulkDelete', '#confirm-delete').on('click.plBulkDelete', '#confirm-delete', function (e) {
            var ids = $(this).data('ids');
            var type = $(this).data('type');
            if (!Array.isArray(ids) || !ids.length || !type) {
                return;
            }
            e.stopImmediatePropagation();

            var checks = ids.map(function (id) {
                return $.ajax({ url: '/api/check-delete/' + type + '/' + id, method: 'GET' });
            });

            $.when.apply($, checks).done(function () {
                var results = ids.length === 1 ? [arguments[0]] : Array.prototype.slice.call(arguments).map(function (r) { return r[0]; });
                var blocked = results.filter(function (r) { return !r || !r.can_delete; });
                if (blocked.length > 0) {
                    $('#delete-message').text(blocked[0].message || 'Alguno de los elementos seleccionados no se puede eliminar.');
                    $('#delete-warning').removeClass('d-none');
                    return;
                }

                var deletes = ids.map(function (id) {
                    return $.ajax({
                        url: '/api/delete/' + type + '/' + id,
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
                    });
                });

                $.when.apply($, deletes).done(function () {
                    $('#delete-modal').modal('hide');
                    location.reload();
                }).fail(function () {
                    alert('Error al eliminar los elementos seleccionados.');
                });
            }).fail(function () {
                alert('Error al verificar la eliminación.');
            });
        });

        function renderPagination() {
            if (!$footer.length) return;

            var info = dt.page.info();
            var currentPage = info.page;
            var totalPages = Math.max(1, info.pages);
            var currentLen = info.length;

            var $nav = $footer.find('.pl-page-nav');
            $nav.empty();

            var $prev = $('<button>', {
                type: 'button',
                class: 'pl-page-arrow',
                'aria-label': 'Página anterior',
                disabled: currentPage <= 0
            }).html('<i class="ri-arrow-left-s-fill"></i>');

            $prev.on('click', function () {
                if (currentPage > 0) {
                    dt.page('previous').draw('page');
                }
            });
            $nav.append($prev);

            var start = Math.max(0, currentPage - 2);
            var end = Math.min(totalPages - 1, currentPage + 2);
            for (var p = start; p <= end; p++) {
                (function (pageIndex) {
                    var $btn = $('<button>', {
                        type: 'button',
                        class: 'pl-page-num' + (pageIndex === currentPage ? ' is-active' : ''),
                        text: pageIndex + 1
                    });
                    $btn.on('click', function () {
                        dt.page(pageIndex).draw('page');
                    });
                    $nav.append($btn);
                })(p);
            }

            var $next = $('<button>', {
                type: 'button',
                class: 'pl-page-arrow',
                'aria-label': 'Página siguiente',
                disabled: currentPage >= totalPages - 1
            }).html('<i class="ri-arrow-right-s-fill"></i>');

            $next.on('click', function () {
                if (currentPage < totalPages - 1) {
                    dt.page('next').draw('page');
                }
            });
            $nav.append($next);

            $footer.find('.pl-page-size').val(String(currentLen));
        }

        $footer.find('.pl-page-size').off('change.pl').on('change.pl', function () {
            var newLen = parseInt(this.value, 10) || 30;
            dt.page.len(newLen).draw();
        });

        dt.on('draw.dt', function () {
            $table.find('thead .pl-check-all').prop('checked', false);
            renderPagination();
        });

        renderPagination();
        return dt;
    };
})(window, jQuery);
