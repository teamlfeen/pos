<?php

namespace App\Http\Controllers\PublicApi;

use App\PublicApi\Cursor;
use App\PublicApi\Customers;
use App\Services\PartyPhones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/** العملاء والولاء (TAS-3371، المرحلة 2): القائمة والبحث بالجوال، والعرض مع المحفظة، والإنشاء والتعديل، وتعديل النقاط */
class CustomerController extends Controller
{
    private function customers(Request $request): Customers
    {
        return new Customers($this->est($request));
    }

    public function index(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:100'], 'updated_since' => ['nullable', 'date']])->validate();
        $c = $this->customers($request);
        $q = $c->query()
            ->when(filled($f['phone'] ?? null), fn ($q) => $q->where('phone', PartyPhones::normalize($f['phone'])))
            ->when(filled($f['email'] ?? null), fn ($q) => $q->where('email', $f['email']))
            ->when(filled($f['search'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$f['search'].'%')->orWhere('code', $f['search'])))
            ->when(filled($f['updated_since'] ?? null), fn ($q) => $q->where('updated_at', '>=', Carbon::parse($f['updated_since'])->tz(config('app.timezone'))));

        return $this->json(Cursor::page($q, $request, fn ($p) => $c->present($p)));
    }

    public function show(Request $request, string $customer): JsonResponse
    {
        $c = $this->customers($request);

        return $this->json($c->present($c->find($customer), true));
    }

    public function store(Request $request): JsonResponse
    {
        $c = $this->customers($request);

        return $this->json($c->present($c->save($this->input($request)), true), 201);
    }

    public function update(Request $request, string $customer): JsonResponse
    {
        $c = $this->customers($request);

        return $this->json($c->present($c->save($this->input($request), $c->find($customer)), true));
    }

    public function points(Request $request, string $customer): JsonResponse
    {
        $c = $this->customers($request);

        return $this->json($c->adjustPoints($c->find($customer), $this->input($request), $this->actor($request)), 201);
    }
}
