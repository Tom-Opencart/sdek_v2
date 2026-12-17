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

    function getCheckedMethods() {
        var result = [];

        $('input[name="shipping_method"]').each(function () {
            var value = String($(this).val() || '');

            if (value.indexOf('sdek_v2.') === 0) {
                result.push(value);
            }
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
        $('#' + MODAL_ID).modal('hide');
    }

    function movePickupControls() {
        $('.sdek-pvz').each(function () {
            var control = $(this);
            var label = control.closest('label');

            if (!label.length) {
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

        $.ajax({
            url: 'index.php?route=extension/shipping/sdek_v2/getMap',
            type: 'post',
            data: 'variants=' + getCheckedMethods().join(',') + '&city_code=' + encodeURIComponent(city_code),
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

                if (currentVariant !== null) {
                    $('input[value="sdek_v2.sdek_v2_' + currentVariant + '"]').prop('checked', true);
                }

                updateCheckoutState();
            }
        });
    };

    $(document).ajaxComplete(movePickupControls);
    $(movePickupControls);
})(window, document);
