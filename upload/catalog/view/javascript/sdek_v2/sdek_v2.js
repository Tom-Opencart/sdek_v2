function sdek_v2_init(collection, type) {
    ymaps.ready(
        function () {
            if (typeof collection != 'undefined' && collection != '') {
                sdek_v2_create_modal();

                var map = new ymaps.Map('sdek_v2_map', {
                        center: collection.data.features[0].geometry.coordinates,
                        controls: collection.controls,
                        zoom: 10,
                    }),
                    cluster = new ymaps.ObjectManager({
                        clusterize: true,
                        gridSize: 32,
                        margin: 20,
                        preset: 'islands#invertedGrayClusterIcons',
                    });

                cluster.add(collection.data);

                map.geoObjects.add(cluster);

                cluster.clusters.events
                    .add('mouseenter', function (e) {
                        cluster.clusters.setClusterOptions(e.get('objectId'), {
                            preset: 'islands#grayClusterIcons'
                        });
                    })
                    .add('mouseleave', function (e) {
                        cluster.clusters.setClusterOptions(e.get('objectId'), {
                            preset: 'islands#invertedGrayClusterIcons'
                        });
                    });

                for (var i in collection.delivery) {
                    switch (i) {
                        case 'pvz':
                            var floatIndex = 2;
                            break;
                        case 'postamat':
                            var floatIndex = 1;
                            break;
                        default:
                            var floatIndex = 0;
                            break;
                    }

                    var delivery = collection.delivery[i],
                        button = new ymaps.control.Button({
                            data: {
                                content: delivery.content,
                                title: delivery.title,
                                code: delivery.code,
                            },
                            options: {
                                selectOnClick: true,
                                size: 'small',
                                float: 'left',
                                floatIndex: floatIndex,
                                maxWidth: 150,
                            }
                        });

                    map.controls.add(button);

                    button.events
                        .add('press', function(e) {
                            target = e.get('target');
                            code = target.data.get('code');

                            map.controls.each(function(e) {
                                if (e.options.getName() == 'button' && e != target && e.deselect()) {
                                    e.deselect();
                                }
                            });

                            cluster.setFilter("object.params.code == code");
                        })
                        .add('deselect', function(e) {
                            cluster.setFilter(false);
                        });
                }

                setTimeout(function () {
                    if (typeof type != 'undefined' && type != '' && $('#sdek_v2_filter_' + type).is('i')) {
                        $('#sdek_v2_filter_' + type).click();
                    }

                    $('#sdek_v2_modal').modal('show');
                }, 100);
            }
        }
    );
}

function sdek_v2_create_modal() {
    $('#sdek_v2_modal').remove();


    html  = '<div id="sdek_v2_modal" class="modal sdek_map">';
    html += '  <div class="modal-dialog modal-lg sdek_modal" style="width: 1200px">';
    html += '    <div class="modal-content">';
    html += '      <div class="modal-header">';
    html += '        <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>';
    html += '        <h4 class="modal-title"><img src="image/catalog/sdek_v2/logo.png" /></h4>';
    html += '      </div>';
    html += '      <div class="modal-body"></div>';
    html += '    </div';
    html += '  </div>';
    html += '</div>';

    $('body').append(html);

    var width = $('#sdek_v2_modal .sdek_modal').width() - 30,
        height = document.documentElement.clientHeight - 150;

    $('#sdek_v2_modal .modal-body').append('<div id="sdek_v2_map" style="width: ' + width + 'px; height: ' + height + 'px;"></div>');
}

let sdek_v2_active, sdek_v2_variant, sdek_v2_variants = [];

function sdek_v2_show_map(city_code, variant, type) {
    $('input[name="shipping_method"]').each(function () {
        let sdek_v2_temp = $(this).val().split('.');

        if (sdek_v2_temp[0] == 'sdek_v2') {
            sdek_v2_variants.push($(this).val());

            if ($(this).is(':checked')) {
                sdek_v2_active = $(this).val();
            }
        }
    });

    sdek_v2_variant = variant;

    $.ajax({
        url: 'index.php?route=extension/shipping/sdek_v2/getMap',
        type: 'post',
        data: 'variants=' + sdek_v2_variants + '&city_code=' + city_code,
        dataType: 'json',
        success: function(json) {
            sdek_v2_init(json, type);
        }
    });
}

function sdek_v2_hide_modal() {
    $('#sdek_v2_modal').modal('hide');
}

function sdek_v2_set_pickup_id(id, type, variant) {
    $.ajax({
        url: 'index.php?route=extension/shipping/sdek_v2/setPickupId',
        type: 'post',
        data: 'id=' + id + '&type=' + type,
        dataType: 'json',
        complete: function() {
            sdek_v2_hide_modal();

            if (variant != null) {
                sdek_v2_variant = variant;
            }

            if (sdek_v2_variant != null) {
                $('input[value="sdek_v2.sdek_v2_' + sdek_v2_variant + '"]').prop('checked', true);
            }

            if (typeof (reloadAll) == 'function') {
                reloadAll();
            }

            setTimeout(function () {
                $('#button-shipping-address,#button-guest-shipping').trigger('click');
            }, 500);

            $('a[href=\'#collapse-shipping-method\']').trigger('click');

            if ($('.fastorder-panel-default').length) {
                $('.shipping-method').load('index.php?route=checkout/oct_fastorder/shipping_method', $('.checkout_form input[type=\'text\'], .checkout_form input[type=\'date\'], .checkout_form input[type=\'datetime-local\'], .checkout_form input[type=\'time\'], .checkout_form input[type=\'password\'], .checkout_form input[type=\'hidden\'], .checkout_form input[type=\'checkbox\']:checked, .checkout_form input[type=\'radio\']:checked, input[name=\'shipping_method\']:first, .checkout_form textarea, .checkout_form select'), function() {
                    $('#cart-table').load('index.php?route=checkout/oct_fastorder/cart', $('.checkout_form input[type=\'text\'], .checkout_form input[type=\'date\'], .checkout_form input[type=\'datetime-local\'], .checkout_form input[type=\'time\'], .checkout_form input[type=\'password\'], .checkout_form input[type=\'hidden\'], .checkout_form input[type=\'checkbox\']:checked, .checkout_form input[type=\'radio\']:checked, .checkout_form textarea, .checkout_form select'));
                });
            }

            if (typeof (update_checkout) == 'function') {
                update_checkout();
            }

            if (typeof (ajax_update_cart) == 'function') {
                ajax_update_cart(true);
            }

            if (typeof (refreshmetods) == 'function') {
                refreshmetods();
            }

            if (typeof (uniShippingUpdate) == 'function') {
                uniShippingUpdate();
            }

            if (typeof (sdek_shipping_widget_update) == 'function') {
                sdek_shipping_widget_update();
            }
        }
    });
};

function sdek_v2_layout() {
    $('.sdek-pvz').each(function() {
        var pvz = $(this);
        var label = pvz.closest('label');

        if (!label.length || (pvz.is(':last-child') && pvz.prev().is('br.sdek-br'))) {
            return;
        }

        pvz.detach();
        label.append('<br class="sdek-br" />').append(pvz);
    });
}

$(document).ajaxComplete(sdek_v2_layout);
$(sdek_v2_layout);
