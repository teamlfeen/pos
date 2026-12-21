{{-- أكواد التتبع والتسويق (TAS-3778): السكربت الرسمي لكل منصة بالمعرّف الذي حفظه التاجر، و storeTrack() تطلق الحدث نفسه على كلها.
     الأحداث: page (زيارة)، وadd (إضافة للسلة)، وbegin (بدء الدفع)، وpurchase (شراء بقيمته) --}}
@php $tr = \App\Support\StoreTracking::ids($store); @endphp
@if ($tr)
    @isset($tr['gtm'])
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',@json($tr['gtm']));</script>
    @endisset
    @isset($tr['ga4'])
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $tr['ga4'] }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config',@json($tr['ga4']));</script>
    @endisset
    @isset($tr['meta'])
        <script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init',@json($tr['meta']));</script>
    @endisset
    @isset($tr['snap'])
        <script>(function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s='script';var r=t.createElement(s);r.async=!0;r.src=n;var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u);})(window,document,'https://sc-static.net/scevent.min.js');snaptr('init',@json($tr['snap']));</script>
    @endisset
    @isset($tr['tiktok'])
        <script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=d.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=d.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};ttq.load(@json($tr['tiktok']));}(window,document,'ttq');</script>
    @endisset
    <script>
        // data: {value, currency, id, items: [{id, name, qty, price}]}
        window.storeTrack = (ev, data = {}) => {
            try {
                const cur = data.currency || @json($store->establishment->currency ?? 'SAR'), v = data.value;
                const ga = {page: null, add: 'add_to_cart', begin: 'begin_checkout', purchase: 'purchase'}[ev];
                const fb = {page: 'PageView', add: 'AddToCart', begin: 'InitiateCheckout', purchase: 'Purchase'}[ev];
                const sn = {page: 'PAGE_VIEW', add: 'ADD_CART', begin: 'START_CHECKOUT', purchase: 'PURCHASE'}[ev];
                const tt = {page: null, add: 'AddToCart', begin: 'InitiateCheckout', purchase: 'CompletePayment'}[ev];
                if (window.gtag && ga) gtag('event', ga, {currency: cur, value: v, transaction_id: data.id, items: (data.items || []).map(i => ({item_id: String(i.id), item_name: i.name, quantity: i.qty, price: i.price}))});
                if (window.dataLayer && @json(isset($tr['gtm']))) dataLayer.push({event: 'lfeen_' + ev, ecommerce: {currency: cur, value: v, transaction_id: data.id}});
                if (window.fbq) fbq('track', fb, v !== undefined ? {value: v, currency: cur, content_ids: (data.items || []).map(i => String(i.id)), content_type: 'product'} : {});
                if (window.snaptr) snaptr('track', sn, v !== undefined ? {price: v, currency: cur, transaction_id: data.id} : {});
                if (window.ttq) { if (ev === 'page') ttq.page(); else ttq.track(tt, {value: v, currency: cur, contents: (data.items || []).map(i => ({content_id: String(i.id), content_name: i.name, quantity: i.qty, price: i.price}))}); }
            } catch (e) {}
        };
        storeTrack('page');
    </script>
@else
    <script>window.storeTrack = () => {};</script>
@endif
