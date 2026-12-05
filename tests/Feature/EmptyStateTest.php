<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\User;
use App\Support\EmptyState;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** TAS-2844: الحالة الفارغة الموحّدة في الجداول، وزر «الأعمدة» داخل رأس الجدول */
class EmptyStateTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_icon_and_hint_follow_the_page_kind(): void
    {
        $this->assertSame('box', EmptyState::kind('products')[0]);
        $this->assertSame('bag', EmptyState::kind('online-orders.index')[0]);
        $this->assertSame('cart', EmptyState::kind('purchase-orders.index')[0]);
        $this->assertSame('truck', EmptyState::kind('suppliers')[0]);
        $this->assertSame('receipt', EmptyState::kind('invoices.index')[0]);
        $this->assertSame('inbox', EmptyState::kind('something-else')[0]);
        $this->assertSame('inbox', EmptyState::kind(null)[0]);

        // كل إرشاد له ترجمة إنجليزية
        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        foreach ([...array_column(EmptyState::KINDS, 1), EmptyState::kind(null)[1]] as $hint) {
            $this->assertArrayHasKey($hint, $en, $hint);
        }
    }

    public function test_filters_are_detected_and_cleared_keeping_the_page_selectors(): void
    {
        $r = Request::create('/products', 'GET', ['page' => 2, 'sort' => 'name', 'tab' => 'all']);
        $this->assertFalse(EmptyState::filtered($r));
        $r = Request::create('/products', 'GET', ['q' => 'x', 'tab' => 'all', 'page' => 2]);
        $this->assertTrue(EmptyState::filtered($r));
        $this->assertSame('http://localhost/products?tab=all', EmptyState::clearUrl($r));
    }

    public function test_empty_row_component_renders_icon_title_hint_and_action(): void
    {
        $html = Blade::render('<table><tbody><x-empty-row cols="4" icon="box" :filtered="false">{{ $t }}<x-slot:action><a href="/new" class="btn">+</a></x-slot:action></x-empty-row></tbody></table>', ['t' => 'لا توجد حركات بعد. تظهر هنا مدفوعات العملاء.']);
        $this->assertStringContainsString('colspan="4"', $html);
        $this->assertStringContainsString('data-empty="empty"', $html);
        $this->assertStringContainsString('empty-state-icon', $html);
        $this->assertMatchesRegularExpression('/empty-state-title">\s*لا توجد حركات بعد\s*</u', $html); // الجملة الأولى عنوان
        $this->assertStringContainsString('تظهر هنا مدفوعات العملاء.', $html); // والباقي إرشاد
        $this->assertStringContainsString('href="/new"', $html);

        $html = Blade::render('<x-empty :filtered="true" clear="/products">لا توجد أصناف</x-empty>');
        $this->assertStringContainsString('data-empty="filtered"', $html);
        $this->assertStringContainsString('لا توجد نتائج مطابقة', $html);
        $this->assertStringContainsString('href="/products"', $html);
        $this->assertStringNotContainsString('لا توجد أصناف', $html);
    }

    public function test_list_pages_show_the_filtered_state_with_clear_filters(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('products', ['q' => 'لا-يوجد-صنف-بهذا-الاسم-xyz']))->assertOk()
            ->assertSee('data-empty="filtered"', false)->assertSee(__('مسح الفلاتر'))
            ->assertSee('href="'.route('products').'" class="btn btn-ghost mt-1" data-empty-clear', false);
        $this->get(route('suppliers', ['q' => 'zzz-لا-يوجد']))->assertOk()->assertSee('data-empty="filtered"', false);
        $this->get(route('invoices.index', ['from' => '2001-01-01', 'to' => '2001-01-02']))->assertOk()
            ->assertSee('data-empty="filtered"', false);
    }

    public function test_pos_shows_the_empty_invoice_state(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('id="empty"', false)->assertSee('data-empty="empty"', false)
            ->assertSee(__('الفاتورة فارغة'))->assertSee(__('امسح الباركود أو ابحث عن صنف لبدء الفاتورة.'));
    }

    public function test_columns_button_lives_in_the_table_header(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));
        // الزر أيقونة في آخر عمود ظاهر من الرأس، ولا صف مستقل فوق الجدول
        $this->assertStringContainsString("last.append(box)", $js);
        $this->assertStringContainsString("'cols-head float-end", $js);
        $this->assertStringNotContainsString("bar.className = 'mb-2 flex justify-end print:hidden'", $js);
        $this->assertStringContainsString("e.key === 'Escape' && box.open", $js);
        $this->assertStringContainsString('.cols-btn', file_get_contents(resource_path('css/app.css')));
    }
}
