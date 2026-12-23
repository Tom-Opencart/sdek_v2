(function (window, document) {
    'use strict';

    var MODAL_ID = 'sdek_v2_modal';
    var MAP_ID = 'sdek_v2_map';
    var currentVariant = null;

    function getDialogWidth() {
        var screenWidth = document.documentElement.clientWidth || 320;

        return Math.min(1200, Math.max(280, screenWidth - 20));
    }

    function openDialogFrame() {
        var dialogWidth = getDialogWidth();
        var dialogHeight = Math.max(300, (document.documentElement.clientHeight || 500) - 150);

        $('#' + MODAL_ID).remove();

        var modal = $('<div>', { id: MODAL_ID, 'class': 'modal sdek_map' });
        var dialog = $('<div>', { 'class': 'modal-dialog modal-lg sdek_modal' }).css('width', dialogWidth + 'px');
        var content = $('<div>', { 'class': 'modal-content' });
        var header = $('<div>', { 'class': 'modal-header' });
        var body = $('<div>', { 'class': 'modal-body' });
        var close = $('<button>', { type: 'button', 'class': 'close', 'data-dismiss': 'modal', 'aria-hidden': 'true' }).html('&times;');
        var title = $('<h4>', { 'class': 'modal-title' }).append($('<img>', { src: 'image/catalog/sdek_v2/logo.png', alt: 'СДЭК' }));
        var mapBox = $('<div>', { id: MAP_ID }).css({ width: (dialogWidth - 30) + 'px', height: dialogHeight + 'px' });

        header.append(close).append(title);
        body.append(mapBox);
        content.append(header).append(body);
        dialog.append(content);
        modal.append(dialog);
        $('body').append(modal);
    }

    function isSimpleCheckout() {
        return $('[id^="simplecheckout_form_"]').length > 0 || $('#simplecheckout_shipping').length > 0;
    }

    function isOcheckout() {
        return $('#ocheckout-form').length > 0 && $('#ock-shipping-block').length > 0;
    }

    function isUnishopCheckout() {
        return $('#unicheckout').length > 0 && $('.unicheckout__shipping').length > 0;
    }

    function addCheckedMethod(result, value) {
        value = String(value || '');

        if (value.indexOf('sdek_v2.') === 0 && result.indexOf(value) === -1) {
            result.push(value);
        }
    }

    function getCheckedMethods() {
        var result = [];

        $('input[name="shipping_method"]').each(function () {
            addCheckedMethod(result, $(this).val());
        });

        $('select[name="shipping_method"]').each(function () {
            addCheckedMethod(result, $(this).val());
        });

        return result;
    }

    function activatePointType(type) {
        if (!type) {
            return;
        }

        var switcher = $('#sdek_v2_filter_' + type);

        if (switcher.is('i')) {
            switcher.trigger('click');
        }
    }

    function addLayerButton(map, objects, item, order) {
        var button = new ymaps.control.Button({
            data: {
                code: item.code,
                title: item.title,
                content: item.content
            },
            options: {
                maxWidth: 150,
                floatIndex: order,
                float: 'left',
                size: 'small',
                selectOnClick: true
            }
        });

        button.events.add('press', function (event) {
            var active = event.get('target');
            var activeCode = active.data.get('code');

            map.controls.each(function (control) {
                if (control.options.getName() === 'button' && control !== active) {
                    control.deselect();
                }
            });

            objects.setFilter('object.params.code == "' + activeCode + '"');
        });

        button.events.add('deselect', function () {
            objects.setFilter(false);
        });

        map.controls.add(button);
    }

    function buildPointObjects(collection) {
        var objects = new ymaps.ObjectManager({
            preset: 'islands#invertedGrayClusterIcons',
            margin: 20,
            gridSize: 32,
            clusterize: true
        });

        objects.add(collection.data);

        function changeHover(preset) {
            return function (event) {
                objects.clusters.setClusterOptions(event.get('objectId'), { preset: preset });
            };
        }

        objects.clusters.events.add('mouseenter', changeHover('islands#grayClusterIcons'));
        objects.clusters.events.add('mouseleave', changeHover('islands#invertedGrayClusterIcons'));

        return objects;
    }

    function renderMap(collection, type) {
        if (!collection || !collection.data || !collection.data.features || !collection.data.features.length) {
            return;
        }

        ymaps.ready(function () {
            openDialogFrame();

            var map = new ymaps.Map(MAP_ID, {
                zoom: 10,
                controls: collection.controls,
                center: collection.data.features[0].geometry.coordinates
            });
            var objects = buildPointObjects(collection);
            var delivery = collection.delivery || {};
            var orders = { pvz: 2, postamat: 1 };

            map.geoObjects.add(objects);

            for (var name in delivery) {
                if (Object.prototype.hasOwnProperty.call(delivery, name)) {
                    addLayerButton(map, objects, delivery[name], orders[name] || 0);
                }
            }

            window.setTimeout(function () {
                activatePointType(type);
                $('#' + MODAL_ID).modal('show');
            }, 100);
        });
    }

    function buildFastOrderFields(withShipping) {
        var selectors = [
            '.checkout_form select',
            '.checkout_form textarea',
            '.checkout_form input[type="text"]',
            '.checkout_form input[type="date"]',
            '.checkout_form input[type="datetime-local"]',
            '.checkout_form input[type="time"]',
            '.checkout_form input[type="password"]',
            '.checkout_form input[type="hidden"]',
            '.checkout_form input[type="checkbox"]:checked',
            '.checkout_form input[type="radio"]:checked'
        ];

        if (withShipping) {
            selectors.push('input[name="shipping_method"]:first');
        }

        return $(selectors.join(', '));
    }

    function updateCheckoutState() {
        if (isOcheckout()) {
            syncOcheckoutPickup();
            return;
        }

        if (isSimpleCheckout() && typeof window.reloadAll === 'function') {
            window.reloadAll();
            return;
        }

        if (isUnishopCheckout()) {
            if (typeof window.uniCheckoutUpdate === 'function') {
                window.uniCheckoutUpdate();
            } else if (typeof window.uniShippingUpdate === 'function') {
                window.uniShippingUpdate();
            }

            return;
        }

        if (typeof window.reloadAll === 'function') {
            window.reloadAll();
        }

        $('a[href="#collapse-shipping-method"]').trigger('click');

        var addressButton = $('#button-shipping-address, #button-guest-shipping');

        window.setTimeout(function () {
            addressButton.trigger('click');
        }, 500);

        if ($('.fastorder-panel-default').length) {
            $('.shipping-method').load(
                'index.php?route=checkout/oct_fastorder/shipping_method',
                buildFastOrderFields(true),
                function () {
                    $('#cart-table').load('index.php?route=checkout/oct_fastorder/cart', buildFastOrderFields(false));
                }
            );
        }

        var hooks = [
            { name: 'update_checkout', args: [] },
            { name: 'ajax_update_cart', args: [true] },
            { name: 'refreshmetods', args: [] },
            { name: 'uniShippingUpdate', args: [] },
            { name: 'sdek_shipping_widget_update', args: [] }
        ];

        hooks.forEach(function (hook) {
            if (typeof window[hook.name] === 'function') {
                window[hook.name].apply(null, hook.args);
            }
        });
    }

    function hideDialog() {
        var dialog = $('#' + MODAL_ID);

        if (dialog.length && typeof dialog.modal === 'function') {
            dialog.modal('hide');
        }
    }

    var ocheckoutSeq = 0;

    function ensureOcheckoutBox(block) {
        var box = document.getElementById('sdek_v2_ocheckout_pickup');

        if (!box) {
            box = document.createElement('div');
            box.id = 'sdek_v2_ocheckout_pickup';
            box.className = 'ock-field sdek_v2_ocheckout_pickup';
            box.style.display = 'none';
        }

        if (block && block.parentNode && box.previousSibling !== block) {
            block.parentNode.insertBefore(box, block.nextSibling);
        }

        return box;
    }

    function hideOcheckoutBox(box) {
        if (!box) {
            return;
        }

        box.style.display = 'none';
        box.innerHTML = '';
    }

    function syncOcheckoutPickup() {
        if (!isOcheckout()) {
            return;
        }

        var block = document.getElementById('ock-shipping-block');

        if (!block) {
            return;
        }

        var box = ensureOcheckoutBox(block);
        var checked = $('input[name="shipping_method"]:checked').val() || '';
        var seq = ++ocheckoutSeq;

        if (checked.indexOf('sdek_v2.') !== 0) {
            hideOcheckoutBox(box);
            return;
        }

        $.ajax({
            url: 'index.php?route=extension/shipping/sdek_v2/pickupState',
            type: 'post',
            data: { code: checked },
            dataType: 'json',
            success: function (response) {
                if (seq !== ocheckoutSeq) {
                    return;
                }

                if (!response || !response.html) {
                    hideOcheckoutBox(box);
                    return;
                }

                box.innerHTML = response.html;
                box.style.display = '';
                ensureOcheckoutBox(block);
            },
            error: function () {
                if (seq === ocheckoutSeq) {
                    hideOcheckoutBox(box);
                }
            }
        });
    }

    var pickupFallbackSeq = 0;
    var pickupFallbackKey = '';
    var mapFailed = false;

    function getPickupFallbackBox() {
        var box = document.getElementById('sdek_v2_pickup_box');

        if (!box) {
            box = document.createElement('div');
            box.id = 'sdek_v2_pickup_box';
            box.className = 'sdek_v2_pickup_box';
            box.style.display = 'none';
        }

        return box;
    }

    function hidePickupFallbackBox(box) {
        pickupFallbackSeq++;

        if (box) {
            box.style.display = 'none';
            box.innerHTML = '';
        }

        pickupFallbackKey = '';
    }

    function hasPickupControl(scope) {
        return scope.length > 0 && scope.find('.sdek-pvz').length > 0;
    }

    function getPickupFallbackState() {
        var input = $('input[name="shipping_method"]:checked').first();

        if (input.length) {
            var label = input.closest('label');
            var item = (label.length ? label : input).closest('.radio, .shipping-method__item');

            return {
                code: String(input.val() || ''),
                anchor: item.length ? item : label,
                existing: hasPickupControl(item) || hasPickupControl(item.next('.form-group')) || label.next('.sdek-pvz').length > 0,
                disabled: input.is(':disabled')
            };
        }

        var select = $('select[name="shipping_method"]').first();

        if (select.length) {
            var block = select.closest('.simplecheckout-block');
            var description = block.length ? block.find('.simplecheckout-methods-description').first() : $();

            return {
                code: String(select.val() || ''),
                anchor: description.length ? description : select,
                existing: hasPickupControl(description) || hasPickupControl(select.closest('.form-group')),
                disabled: select.find('option:selected').is(':disabled')
            };
        }

        return { code: '', anchor: $(), existing: false, disabled: false };
    }

    function syncPickupFallback(force) {
        if (isOcheckout()) {
            return;
        }

        var box = getPickupFallbackBox();
        var state = getPickupFallbackState();

        if (!state.code || state.disabled || (state.existing && !mapFailed) || state.code.indexOf('sdek_v2.') !== 0) {
            hidePickupFallbackBox(box);
            return;
        }

        if (!force && state.code === pickupFallbackKey && box.parentNode) {
            if ($(state.anchor).next(box)[0] !== box) {
                $(state.anchor).after(box);
            }

            return;
        }

        var seq = ++pickupFallbackSeq;
        var code = state.code;
        var anchor = state.anchor;

        $.ajax({
            url: 'index.php?route=extension/shipping/sdek_v2/pickupState',
            type: 'post',
            data: { code: code },
            dataType: 'json',
            success: function (response) {
                if (seq !== pickupFallbackSeq) {
                    return;
                }

                if (!response || !response.html) {
                    hidePickupFallbackBox(box);
                    return;
                }

                if (!$.contains(document, anchor[0])) {
                    box.style.display = 'none';
                    box.innerHTML = '';
                    pickupFallbackKey = '';
                    return;
                }

                box.innerHTML = response.html;
                box.style.display = '';
                $(anchor).after(box);
                pickupFallbackKey = code;
            },
            error: function () {
                if (seq === pickupFallbackSeq) {
                    hidePickupFallbackBox(box);
                }
            }
        });
    }

    function selectShippingMethod(code) {
        $('input[name="shipping_method"]').filter(function () {
            return $(this).val() === code && !$(this).is(':disabled');
        }).prop('checked', true);

        var select = $('select[name="shipping_method"]');

        if (select.length) {
            var option = select.find('option').filter(function () {
                return $(this).val() === code && !$(this).is(':disabled');
            });

            if (option.length) {
                select.val(code);
            }
        }
    }

    function findPickupRadio(control, label) {
        var radio = label.closest('.radio, .shipping-method__item').find('input[name="shipping_method"]');

        if (!radio.length) {
            radio = control.closest('.form-group').prev('.radio').find('input[name="shipping_method"]');
        }

        return radio;
    }

    function movePickupControls() {
        $('.sdek-pvz').each(function () {
            var control = $(this);
            var label = control.closest('label');

            if (!label.length) {
                var select = $('select[name="shipping_method"]').first();

                if (select.length && select.find('option:selected').is(':disabled')) {
                    control.remove();
                }

                return;
            }

            var radio = findPickupRadio(control, label);

            if (radio.length && radio.is(':disabled')) {
                control.remove();
                return;
            }

            if (isSimpleCheckout() && label.closest('.form-group').length) {
                control.detach();
                label.after(control);

                if (!label.text().trim() && !label.find('img, input').length) {
                    label.remove();
                }

                return;
            }

            if (isUnishopCheckout()) {
                control.detach();
                label.after(control);

                return;
            }

            if (control.is(':last-child') && control.prev().is('br.sdek-br')) {
                return;
            }

            control.detach();
            label.append('<br class="sdek-br" />').append(control);
        });
    }

    window.sdek_v2_show_map = function (city_code, variant, type) {
        currentVariant = variant;

        if (typeof window.ymaps === 'undefined') {
            mapFailed = true;
            selectShippingMethod('sdek_v2.sdek_v2_' + variant);
            syncPickupFallback(true);
            return;
        }

        var variants = getCheckedMethods();
        var method = 'sdek_v2.sdek_v2_' + variant;

        if (variant && variants.indexOf(method) === -1) {
            variants.push(method);
        }

        $.ajax({
            url: 'index.php?route=extension/shipping/sdek_v2/getMap',
            type: 'post',
            data: 'variants=' + variants.join(',') + '&city_code=' + encodeURIComponent(city_code),
            dataType: 'json',
            success: function (response) {
                if (response && response.data && response.data.features && response.data.features.length) {
                    renderMap(response, type);
                }
            }
        });
    };

    window.sdek_v2_set_pickup_id = function (id, type, variant) {
        $.ajax({
            url: 'index.php?route=extension/shipping/sdek_v2/setPickupId',
            type: 'post',
            data: 'id=' + encodeURIComponent(id) + '&type=' + encodeURIComponent(type),
            dataType: 'json',
            complete: function () {
                hideDialog();

                if (typeof variant !== 'undefined' && variant !== null && variant !== '') {
                    currentVariant = variant;
                }

                if (currentVariant !== null && currentVariant !== '') {
                    selectShippingMethod('sdek_v2.sdek_v2_' + currentVariant);
                }

                if (isOcheckout()) {
                    var radio = currentVariant !== null && currentVariant !== ''
                        ? $('input[name="shipping_method"][value="sdek_v2.sdek_v2_' + currentVariant + '"]:checked')
                        : $();

                    if (radio.length) {
                        radio[0].dispatchEvent(new Event('change', { bubbles: true }));
                    } else {
                        syncOcheckoutPickup();
                    }

                    return;
                }

                updateCheckoutState();
                syncPickupFallback(true);
            }
        });
    };

    $(document).ajaxComplete(function (event, xhr, settings) {
        movePickupControls();

        if (settings && settings.url && String(settings.url).indexOf('route=extension/shipping/sdek_v2/pickupState') !== -1) {
            return;
        }

        syncPickupFallback();
    });
    $(movePickupControls);
    $(document).on('change', 'input[name="shipping_method"], select[name="shipping_method"]', function () {
        window.setTimeout(function () {
            syncPickupFallback();
        }, 0);
    });
    document.addEventListener('ocheckout:updated', function () {
        syncOcheckoutPickup();
    });
    $(function () {
        syncOcheckoutPickup();
        syncPickupFallback();
    });
})(window, document);
