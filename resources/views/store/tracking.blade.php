{{-- أدوات التسويق والتحليلات (TAS-4162، فوق TAS-3778): السكربت الرسمي لكل أداة مفعّلة بالمعرّف الذي حفظه التاجر،
     و storeTrack(event, data) تطلق الحدث (بأسماء GA4) على كل أداة تدعمه من الأحداث التي اختارها التاجر، ومعه معرّف الحدث لمنع التكرار مع الخادم.
     data: {value, currency, id (رقم الطلب), event_id, search_term, list, items: [{id, name, qty, price, category}]} --}}
@php
    $mkSet = \App\Marketing\MarketingTools::settings($store);
    $tr = \App\Marketing\MarketingTools::active($store, $mkSet);
    $mkEvents = $mkSet['events'];
    $gtagIds = array_values(array_filter([$tr['ga4']['id'] ?? null, $tr['gads']['id'] ?? null]));
@endphp
@if ($tr && $mkEvents)
    @isset($tr['gtm'])
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',@json($tr['gtm']['id']));</script>
    @endisset
    @if ($gtagIds)
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gtagIds[0] }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());@isset($tr['ga4'])gtag('config',@json($tr['ga4']['id']),{send_page_view:@json(in_array('page_view', $mkEvents, true))});@endisset @isset($tr['gads'])gtag('config',@json($tr['gads']['id']));@endisset</script>
    @endif
    @isset($tr['meta'])
        <script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init',@json($tr['meta']['id']));</script>
    @endisset
    @isset($tr['snap'])
        <script>(function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s='script';var r=t.createElement(s);r.async=!0;r.src=n;var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u);})(window,document,'https://sc-static.net/scevent.min.js');snaptr('init',@json($tr['snap']['id']));</script>
    @endisset
    @isset($tr['tiktok'])
        <script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=d.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=d.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};ttq.load(@json($tr['tiktok']['id']));}(window,document,'ttq');</script>
    @endisset
    @isset($tr['x'])
        <script>!function(e,t,n,s,u,a){e.twq||(s=e.twq=function(){s.exe?s.exe.apply(s,arguments):s.queue.push(arguments);},s.version='1.1',s.queue=[],u=t.createElement(n),u.async=!0,u.src='https://static.ads-twitter.com/uwt.js',a=t.getElementsByTagName(n)[0],a.parentNode.insertBefore(u,a))}(window,document,'script');twq('config',@json($tr['x']['id']));</script>
    @endisset
    @isset($tr['clarity'])
        <script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script",@json($tr['clarity']['id']));</script>
    @endisset
    @isset($tr['hotjar'])
        <script>(function(h,o,t,j,a,r){h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};h._hjSettings={hjid:{{ (int) $tr['hotjar']['id'] }},hjsv:6};a=o.getElementsByTagName('head')[0];r=o.createElement('script');r.async=1;r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;a.appendChild(r);})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');</script>
    @endisset
    @isset($tr['crazyegg'])
        <script async src="https://script.crazyegg.com/pages/scripts/{{ substr($tr['crazyegg']['id'], 0, 4) }}/{{ substr($tr['crazyegg']['id'], 4) }}.js"></script>
    @endisset
    @isset($tr['contentsquare'])
        <script async src="https://t.contentsquare.net/uxa/{{ $tr['contentsquare']['id'] }}.js"></script>
    @endisset
    @isset($tr['yandex'])
        <script>(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};m[i].l=1*new Date();k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})(window,document,"script","https://mc.yandex.ru/metrika/tag.js","ym");ym({{ (int) $tr['yandex']['id'] }},"init",{clickmap:true,trackLinks:true,accurateTrackBounce:true});</script>
    @endisset
    @isset($tr['smartarget'])
        <script async src="https://smartarget.online/loader.js?u={{ rawurlencode($tr['smartarget']['id']) }}"></script>
    @endisset
    <script>
        (() => {
            const EV = new Set(@json($mkEvents)), CUR = @json($store->establishment->currency ?? 'SAR');
            const T = @json(collect($tr)->map(fn ($f, $k) => $k === 'x' ? ($f['events'] ?? []) : ($k === 'gads' ? $f['id'].'/'.$f['label'] : ($k === 'yandex' ? (int) $f['id'] : true)))->all());
            const ALIAS = {page: 'page_view', add: 'add_to_cart', begin: 'begin_checkout'}; // أسماء TAS-3778
            const FB = {page_view: 'PageView', search: 'Search', view_item: 'ViewContent', add_to_wishlist: 'AddToWishlist', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', add_payment_info: 'AddPaymentInfo', purchase: 'Purchase'};
            const TT = {search: 'Search', view_item: 'ViewContent', add_to_wishlist: 'AddToWishlist', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', add_payment_info: 'AddPaymentInfo', purchase: 'CompletePayment'};
            const SC = {page_view: 'PAGE_VIEW', search: 'SEARCH', view_item_list: 'LIST_VIEW', view_item: 'VIEW_CONTENT', add_to_wishlist: 'ADD_TO_WISHLIST', add_to_cart: 'ADD_CART', begin_checkout: 'START_CHECKOUT', add_payment_info: 'ADD_BILLING', purchase: 'PURCHASE'};
            const rnd = () => Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
            window.storeTrack = (ev, data = {}) => {
                try {
                    ev = ALIAS[ev] || ev;
                    if (!EV.has(ev)) return;
                    const items = (data.items || []).map(i => ({id: String(i.id), name: i.name || '', qty: Number(i.qty || 1), price: i.price !== undefined ? Number(i.price) : undefined, category: i.category}));
                    const cur = data.currency || CUR;
                    const value = data.value !== undefined ? Number(data.value) : (items.length && items.every(i => i.price !== undefined) ? +items.reduce((s, i) => s + i.price * i.qty, 0).toFixed(2) : undefined);
                    // الشراء بمعرّف ثابت من رقم الطلب، فيطابق ما يرسله الخادم وتحتسبه المنصة مرة واحدة
                    const eid = data.event_id || (ev === 'purchase' && data.id ? 'purchase_' + data.id : ev + '_' + rnd());
                    const gaItems = items.map(i => ({item_id: i.id, item_name: i.name, quantity: i.qty, price: i.price, item_category: i.category, item_list_name: data.list}));
                    const ga = Object.fromEntries(Object.entries({currency: value !== undefined ? cur : undefined, value, transaction_id: data.id, search_term: data.search_term, item_list_name: data.list, shipping_tier: data.shipping_tier, payment_type: data.payment_type, items: gaItems.length ? gaItems : undefined}).filter(([, v]) => v !== undefined));
                    if (T.ga4 && window.gtag && ev !== 'page_view') gtag('event', ev, {...ga, send_to: @json($tr['ga4']['id'] ?? null)});
                    if (T.gads && window.gtag && ev === 'purchase') gtag('event', 'conversion', {send_to: T.gads, value, currency: cur, transaction_id: data.id});
                    // طبقة البيانات لمدير الوسوم: تفريغ ecommerce السابق ثم الحدث بصيغة GA4
                    if (T.gtm) { window.dataLayer = window.dataLayer || []; dataLayer.push({ecommerce: null}); dataLayer.push({event: ev, event_id: eid, search_term: data.search_term, ecommerce: ev === 'page_view' ? undefined : ga}); }
                    const ids = items.map(i => i.id);
                    if (T.meta && window.fbq) {
                        const d = Object.fromEntries(Object.entries({value, currency: value !== undefined ? cur : undefined, content_ids: ids.length ? ids : undefined, content_type: ids.length ? 'product' : undefined, search_string: data.search_term, num_items: items.length || undefined}).filter(([, v]) => v !== undefined));
                        FB[ev] ? fbq('track', FB[ev], d, {eventID: eid}) : fbq('trackCustom', ev, d, {eventID: eid});
                    }
                    if (T.tiktok && window.ttq) {
                        if (ev === 'page_view') ttq.page();
                        else if (TT[ev]) ttq.track(TT[ev], {value, currency: cur, query: data.search_term, content_type: 'product', contents: items.map(i => ({content_id: i.id, content_name: i.name, quantity: i.qty, price: i.price}))}, {event_id: eid});
                    }
                    if (T.snap && window.snaptr && SC[ev]) snaptr('track', SC[ev], {price: value, currency: cur, transaction_id: data.id, item_ids: ids, number_items: items.reduce((s, i) => s + i.qty, 0) || undefined, search_string: data.search_term, client_dedup_id: eid});
                    if (T.x && window.twq && T.x[ev]) twq('event', T.x[ev], {value, currency: cur, conversion_id: eid, search_string: data.search_term, contents: items.map(i => ({content_id: i.id, content_name: i.name, num_items: i.qty, content_price: i.price}))});
                    if (T.yandex && window.ym && ev !== 'page_view') ym(T.yandex, 'reachGoal', ev, value !== undefined ? {order_price: value, currency: cur} : undefined);
                } catch (e) {}
            };
            window.storeTrackOn = true;
            storeTrack('page_view');
        })();
    </script>
@else
    <script>window.storeTrack = () => {};</script>
@endif
