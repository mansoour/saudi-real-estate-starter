{{--
    Marketing tags (App\Support\Tracking): Google Analytics 4 and the Meta, TikTok and Snap pixels,
    with the shop's events for this page. Nothing loads until the visitor chose "Accept all" in the
    cookie notice; when they do on this page, the cookie notice starts it (window.saasTracking.start).
    Each event is sent to every tag in its own words.
--}}
@php
    $tracking = app(\App\Support\Tracking::class);
    $ids = $tracking->ids();
@endphp
@if ($ids !== [])
    <script>
        window.saasTracking = {
            ids: @js($ids),
            events: @js($tracking->events(request())),
            started: false,
            start: function () {
                if (this.started) { return; }
                this.started = true;
                var ids = this.ids, w = window, d = document;
                function load(src) { var s = d.createElement('script'); s.async = true; s.src = src; d.head.appendChild(s); }
                if (ids.ga4) {
                    load('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ids.ga4));
                    w.dataLayer = w.dataLayer || [];
                    w.gtag = function () { w.dataLayer.push(arguments); };
                    w.gtag('js', new Date());
                    w.gtag('config', ids.ga4);
                }
                if (ids.meta && ! w.fbq) {
                    var f = w.fbq = function () { f.callMethod ? f.callMethod.apply(f, arguments) : f.queue.push(arguments); };
                    w._fbq = w._fbq || f; f.push = f; f.loaded = true; f.version = '2.0'; f.queue = [];
                    load('https://connect.facebook.net/en_US/fbevents.js');
                    w.fbq('init', ids.meta);
                    w.fbq('track', 'PageView');
                }
                if (ids.tiktok && ! w.ttq) {
                    var ttq = w.ttq = [];
                    ttq.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie'];
                    ttq.setAndDefer = function (target, method) { target[method] = function () { target.push([method].concat(Array.prototype.slice.call(arguments, 0))); }; };
                    for (var i = 0; i < ttq.methods.length; i++) { ttq.setAndDefer(ttq, ttq.methods[i]); }
                    ttq.instance = function (id) { var e = ttq._i[id] || []; for (var n = 0; n < ttq.methods.length; n++) { ttq.setAndDefer(e, ttq.methods[n]); } return e; };
                    ttq.load = function (id, options) {
                        var url = 'https://analytics.tiktok.com/i18n/pixel/events.js';
                        ttq._i = ttq._i || {}; ttq._i[id] = []; ttq._i[id]._u = url; ttq._t = ttq._t || {}; ttq._t[id] = +new Date(); ttq._o = ttq._o || {}; ttq._o[id] = options || {};
                        load(url + '?sdkid=' + encodeURIComponent(id) + '&lib=ttq');
                    };
                    w.TiktokAnalyticsObject = 'ttq';
                    ttq.load(ids.tiktok);
                    ttq.page();
                }
                if (ids.snap && ! w.snaptr) {
                    var snap = w.snaptr = function () { snap.handleRequest ? snap.handleRequest.apply(snap, arguments) : snap.queue.push(arguments); };
                    snap.queue = [];
                    load('https://sc-static.net/scevent.min.js');
                    w.snaptr('init', ids.snap);
                    w.snaptr('track', 'PAGE_VIEW');
                }
                this.events.forEach(this.send.bind(this));
            },
            send: function (event) {
                var w = window, data = event.data, items = data.items || [];
                var ids = items.map(function (item) { return item.id; });
                var count = items.reduce(function (sum, item) { return sum + item.quantity; }, 0);
                var names = {
                    view_item: ['ViewContent', 'ViewContent', 'VIEW_CONTENT'],
                    add_to_cart: ['AddToCart', 'AddToCart', 'ADD_CART'],
                    begin_checkout: ['InitiateCheckout', 'InitiateCheckout', 'START_CHECKOUT'],
                    purchase: ['Purchase', 'CompletePayment', 'PURCHASE'],
                }[event.name];
                if (! names) { return; }
                if (w.gtag) {
                    w.gtag('event', event.name, {
                        currency: data.currency, value: data.value, transaction_id: data.transaction_id, tax: data.tax, shipping: data.shipping,
                        items: items.map(function (item) { return { item_id: item.id, item_name: item.name, price: item.price, quantity: item.quantity }; }),
                    });
                }
                if (w.fbq) {
                    w.fbq('track', names[0], {
                        currency: data.currency, value: data.value, content_type: 'product', content_ids: ids, num_items: count,
                        contents: items.map(function (item) { return { id: item.id, quantity: item.quantity, item_price: item.price }; }),
                    }, data.transaction_id ? { eventID: 'order-' + data.transaction_id } : undefined);
                }
                if (w.ttq) {
                    w.ttq.track(names[1], {
                        currency: data.currency, value: data.value, content_type: 'product',
                        contents: items.map(function (item) { return { content_id: item.id, content_name: item.name, price: item.price, quantity: item.quantity }; }),
                    }, data.transaction_id ? { event_id: 'order-' + data.transaction_id } : undefined);
                }
                if (w.snaptr) {
                    w.snaptr('track', names[2], { currency: data.currency, price: data.value, item_ids: ids, number_items: count, transaction_id: data.transaction_id });
                }
            },
        };
        @if ($tracking->consented(request()))
            window.saasTracking.consented = true;
            window.saasTracking.start();
        @endif
    </script>
@endif
