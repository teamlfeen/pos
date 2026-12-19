<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Services\Messaging;
use App\Services\StoreCustomers;
use App\Support\StoreDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * مراسلة العميل للمتجر (TAS-2916): «رسائلي» في حسابه، و«تواصل مع المتجر» من صفحة الطلب دون دخول،
 * والمحادثة نفسها برابطها السري (/c/{token}) الذي يصله في إشعار الرد.
 */
class StoreMessageController extends Controller
{
    public function index(string $slug): View|RedirectResponse
    {
        $store = $this->shop($slug);
        $customer = StoreCustomers::current($store->establishment_id);
        if (! $customer) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'messages']));
        }

        return view('store.messages', $this->shared($store) + [
            'conversations' => Conversation::where('establishment_id', $store->establishment_id)->where('channel', 'customer')->where('party_id', $customer->id)
                ->with('order:id,number', 'latestMessage')->orderByDesc('last_message_at')->paginate(15),
            'orders' => OnlineOrder::where('establishment_id', $store->establishment_id)->where('party_id', $customer->id)->latest('id')->limit(20)->get(['id', 'public_token', 'number', 'created_at']),
        ]);
    }

    /** محادثة جديدة من «رسائلي» (يختار العميل طلبًا من طلباته اختياريًا) */
    public function store(Request $request, string $slug): RedirectResponse
    {
        $store = $this->shop($slug);
        $customer = StoreCustomers::current($store->establishment_id) ?? abort(401);
        $data = $this->validated($request, ['order' => ['nullable', 'string', 'size:40']]);
        $order = ($data['order'] ?? null) ? OnlineOrder::where('establishment_id', $store->establishment_id)->where('party_id', $customer->id)->where('public_token', $data['order'])->first() : null;

        return $this->open($request, $store, $customer->id, $order, $data);
    }

    /** «تواصل مع المتجر» من صفحة الطلب: المحادثة المفتوحة للطلب إن وُجدت، وإلا نموذج رسالة جديدة */
    public function order(string $token): View|RedirectResponse
    {
        $order = $this->orderBy($token);
        if ($c = Conversation::where('online_order_id', $order->id)->where('channel', 'customer')->where('status', 'open')->latest('id')->first()) {
            return redirect(StoreDomain::route('store.conversation', $c->access_token));
        }

        return view('store.conversation', $this->shared($order->store) + ['c' => null, 'order' => $order]);
    }

    public function orderStore(Request $request, string $token): RedirectResponse
    {
        $order = $this->orderBy($token);

        return $this->open($request, $order->store, $order->party_id, $order, $this->validated($request));
    }

    public function show(string $token): View
    {
        $c = $this->conversation($token);
        Messaging::markRead($c, 'other');

        return view('store.conversation', $this->shared($c->store) + ['c' => $c->load('order:id,public_token,number', 'messages'), 'order' => $c->order]);
    }

    public function reply(Request $request, string $token): RedirectResponse
    {
        $c = $this->conversation($token);
        $data = $request->validate(Messaging::rules(), [], Messaging::attributes());
        Messaging::post($c, 'customer', $data['body'] ?? null, $request->file('files', []));

        return redirect(StoreDomain::route('store.conversation', $c->access_token).'#end')->with('status', __('أُرسلت رسالتك.'));
    }

    public function file(Request $request, string $token, ConversationMessage $message, int $n): StreamedResponse
    {
        return InboxController::download($this->conversation($token), $message, $n, $request->boolean('download'));
    }

    private function open(Request $request, OnlineStore $store, ?int $partyId, ?OnlineOrder $order, array $data): RedirectResponse
    {
        $c = Messaging::start([
            'establishment_id' => $store->establishment_id, 'channel' => 'customer', 'online_store_id' => $store->id,
            'party_id' => $partyId, 'online_order_id' => $order?->id,
            'subject' => trim((string) ($data['subject'] ?? '')) ?: ($order ? __('بخصوص طلبي #:n', ['n' => $order->number]) : __('استفسار')),
        ], 'customer', $data['body'] ?? null, $request->file('files', []));

        return redirect(StoreDomain::route('store.conversation', $c->access_token))->with('status', __('وصلت رسالتك إلى المتجر، وسنبلغك عند الرد.'));
    }

    private function validated(Request $request, array $extra = []): array
    {
        return $request->validate(['subject' => ['nullable', 'string', 'max:160']] + $extra + Messaging::rules(), [], Messaging::attributes() + ['subject' => __('الموضوع')]);
    }

    private function conversation(string $token): Conversation
    {
        $c = Conversation::with('store.establishment', 'establishment')->where('access_token', $token)->where('channel', 'customer')->firstOrFail();
        abort_unless($c->store && Messaging::customersOn($c->establishment), 404);

        return $c;
    }

    private function orderBy(string $token): OnlineOrder
    {
        $order = OnlineOrder::with('store.establishment')->where('public_token', $token)->firstOrFail();
        abort_unless(Messaging::customersOn($order->store->establishment), 404);

        return $order;
    }

    private function shop(string $slug): OnlineStore
    {
        $store = OnlineStore::with('establishment')->where('slug', $slug)->firstOrFail();
        abort_unless(Messaging::customersOn($store->establishment), 404);

        return $store;
    }

    private function shared(OnlineStore $store): array
    {
        return app(StorefrontController::class)->sharedFor($store);
    }
}
