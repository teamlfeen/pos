<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureRoutePermission;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** سجل الصلاحيات (قسم ← صفحة ← إجراء): التغطية، والمنع، والتوافق مع الأدوار القديمة، ومحرر الأدوار */
class PermissionRegistryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('role', 'owner')->firstOrFail();
    }

    private function userWith(array $permissions, string $name = 'دور تجربة'): User
    {
        $role = Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => $name, 'permissions' => $permissions]);
        $user = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => $name, 'email' => md5($name.microtime()).'@test.sa',
            'role' => 'employee', 'role_id' => $role->id, 'password' => 'Pass@1234']);
        $user->branches()->attach(Branch::where('establishment_id', $this->owner->establishment_id)->pluck('id'));

        return $user;
    }

    public function test_every_protected_route_belongs_to_a_page_in_the_registry(): void
    {
        $missing = [];
        foreach (app('router')->getRoutes() as $route) {
            $name = $route->getName();
            if ($name && in_array('auth', $route->gatherMiddleware(), true) && ! Permissions::isOpen($name) && ! Permissions::pageFor($name)) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'مسارات محمية بلا صفحة في App\Support\Permissions::SECTIONS');
    }

    public function test_actions_are_derived_from_route_names(): void
    {
        $this->assertSame('invoices.view', Permissions::keyFor('invoices.index'));
        $this->assertSame('invoices.print', Permissions::keyFor('invoices.pdf'));
        $this->assertSame('quotations.create', Permissions::keyFor('quotations.store', 'POST'));
        $this->assertSame('quotations.cancel', Permissions::keyFor('quotations.cancel', 'POST'));
        $this->assertSame('price-lists.export', Permissions::keyFor('price-lists.export'));
        $this->assertSame('returns.create', Permissions::keyFor('pos.returns.store', 'POST'));
        $this->assertSame('stock-counts.edit', Permissions::keyFor('products.adjust', 'POST'));
        $this->assertNull(Permissions::keyFor('dashboard'));
        $this->assertContains('purchase-orders.approve', Permissions::keys());
        $this->assertContains('stock-cost', Permissions::keys());
    }

    /** الدور القديم لا يفقد شيئًا: كل صفحة يمنعها السجل كان الكونترولر يمنعها أصلًا */
    public function test_default_roles_lose_no_page_they_could_open_before(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => $r->getName() && in_array('GET', $r->methods(), true)
            && in_array('auth', $r->gatherMiddleware(), true) && ! str_contains($r->uri(), '{') && ! Permissions::isOpen($r->getName()));
        $this->assertGreaterThan(80, $routes->count());

        $lost = [];
        // دور «موظف استقبال» جديد (TAS-3286) لا صفحات سابقة له يحافظ عليها
        foreach (Role::where('establishment_id', $this->owner->establishment_id)->whereNotIn('name', array_keys(Role::WORKSHOP_DEFAULTS))->get() as $role) {
            $user = User::where('role_id', $role->id)->first() ?? $this->userWith($role->permissions, 'نسخة '.$role->name);
            foreach ($routes as $route) {
                if ($user->canRoute($route->getName())) {
                    continue;
                }
                $status = $this->actingAs($user)->withoutMiddleware(EnsureRoutePermission::class)->get('/'.ltrim($route->uri(), '/'))->getStatusCode();
                if ($status === 200) {
                    $lost[] = $role->name.': '.$route->getName();
                }
            }
        }
        $this->assertSame([], $lost, 'أدوار صارت ممنوعة من صفحات كانت تفتحها');
    }

    public function test_legacy_permissions_expand_to_every_action_of_their_pages(): void
    {
        $perms = Permissions::fromLegacy(['purchase']);
        $this->assertContains('purchase-orders.approve', $perms);
        $this->assertContains('purchases.print', $perms);
        $this->assertNotContains('pos.view', $perms);
        // إضافة صنف تحتاج صلاحية المخزون حتى في الصفحة المتاحة للجميع
        $this->assertContains('products.view', $perms);
        $this->assertNotContains('products.create', $perms);
        $this->assertContains('products.create', Permissions::fromLegacy(['stock']));
    }

    public function test_route_without_its_action_is_forbidden_and_with_it_allowed(): void
    {
        $viewer = $this->userWith(Permissions::compile(['purchase-orders.view']));
        $this->actingAs($viewer)->get(route('purchase-orders.index'))->assertOk();
        $this->actingAs($viewer)->get(route('purchase-orders.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('pos'))->assertForbidden();
        $this->actingAs($viewer)->get(route('invoices.index'))->assertForbidden();
        $this->assertTrue($viewer->can('purchase-orders.view'));
        $this->assertFalse($viewer->can('purchase-orders.create'));
        // الصلاحية القديمة تُشتق لتعمل فحوص الكونترولر
        $this->assertTrue($viewer->can('purchase'));

        // القسم المرفوع من الدور يُخفى من القائمة
        $this->actingAs($viewer)->get(route('purchase-orders.index'))->assertDontSee(route('purchases.index'), false);
    }

    public function test_compile_derives_old_permissions_without_escalation(): void
    {
        $perms = Permissions::compile(['attendance.view', 'attendance.edit', 'reports.view', 'vouchers.view', 'nope', 'stock-cost']);
        $this->assertContains(Permissions::MARK, $perms);
        $this->assertContains('hr-attendance', $perms);
        $this->assertContains('hr', $perms); // القسم الأب للصلاحية الفرعية
        $this->assertContains('reports', $perms);
        $this->assertNotContains('manage-cash', $perms); // السندات مشتركة (الصندوق أو التقارير)، ويكفيها reports المشتقة من غيرها
        $this->assertNotContains('nope', $perms);
        $this->assertContains('stock-cost', $perms);
        $this->assertContains('manage-cash', Permissions::compile(['vouchers.view']));
        // الأصناف متاحة للعرض للجميع: عرضها لا يمنح صلاحية المخزون
        $this->assertNotContains('stock', Permissions::compile(['products.view']));
        $this->assertContains('stock', Permissions::compile(['products.create']));
        // مفاتيح قديمة من عميل قديم: تُوسَّع إلى صفحاتها دون صلاحية لم تكن له (طلب الفاتورة لا يمنح البيع)
        $old = Permissions::compile(['request-invoice']);
        $this->assertContains('invoice-requests.create', $old);
        $this->assertContains('pos.view', $old);
        $this->assertNotContains('sell', $old);
    }

    public function test_pos_offers_quick_add_only_with_the_create_product_action(): void
    {
        // طلب حسن #122: من يملك «المخزون» دون «إضافة صنف» لا يرى زر الإضافة السريعة الذي يرفضه الحفظ
        $pos = route('pos', ['register' => \App\Models\CashRegister::whereIn('branch_id', Branch::where('establishment_id', $this->owner->establishment_id)->pluck('id'))->value('id')]);
        $editor = $this->userWith(Permissions::compile(['pos.view', 'products.view', 'products.edit']), 'محرر أصناف');
        $this->assertTrue($editor->can('stock'));
        $this->actingAs($editor)->get($pos)->assertOk()->assertSee('CAN_ADD = false', false);
        $this->post(route('products.quick'), ['name' => 'صنف سريع', 'price' => 7])->assertForbidden();

        $creator = $this->userWith(Permissions::compile(['pos.view', 'products.view', 'products.create']), 'منشئ أصناف');
        $this->actingAs($creator)->get($pos)->assertOk()->assertSee('CAN_ADD = true', false);
    }

    public function test_add_and_import_buttons_follow_their_actions_including_the_empty_state(): void
    {
        // TAS-2675: دور «عرض وتعديل» كان يرى «+ صنف» و«استيراد» في الحالة الفارغة فيرجع الحفظ 403
        $add = 'openProduct({type: "stock"';
        $import = route('imports.index', ['type' => 'products']);
        $empty = route('products');
        \App\Models\Product::withoutGlobalScopes()->where('establishment_id', $this->owner->establishment_id)->update(['deleted_at' => now()]);
        $pages = [
            [route('customers'), 'openForm("dlg-customer")', ['parties.view'], 'parties.create'],
            [route('influencers.index'), "openForm('dlg-inf'", ['influencers.view'], 'influencers.create'],
            [route('quotations.index'), route('quotations.create'), ['quotations.view'], 'quotations.create'],
        ];

        $editor = $this->userWith(Permissions::compile(['products.view', 'products.edit']), 'محرر أصناف');
        $this->actingAs($editor)->get($empty)->assertOk()->assertSee('لا توجد أصناف بعد')->assertDontSee($add, false)->assertDontSee($import, false);
        $creator = $this->userWith(Permissions::compile(['products.view', 'products.create', 'imports.view']), 'منشئ أصناف');
        $this->actingAs($creator)->get($empty)->assertOk()->assertSee($add, false)->assertSee($import, false);

        foreach ($pages as [$url, $button, $view, $create]) {
            $this->actingAs($this->userWith(Permissions::compile($view), 'عرض '.$create))->get($url)->assertOk()->assertDontSee($button, false);
            $this->actingAs($this->userWith(Permissions::compile([...$view, $create]), 'إضافة '.$create))->get($url)->assertOk()->assertSee($button, false);
        }
    }

    public function test_roles_table_sorts_by_its_columns(): void
    {
        Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'أ مراجع', 'permissions' => Permissions::compile(['purchases.view'])]);
        Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'ي مدير شامل', 'permissions' => Permissions::compile(['pos.view', 'products.view', 'products.create', 'purchases.view', 'purchases.print'])]);
        $url = fn (array $q) => route('roles.index', $q);
        $page = $this->actingAs($this->owner)->get(route('roles.index'))->assertOk();
        // رؤوس قابلة للترتيب بنمط جدول الفروع (TAS-2713)
        foreach (['name', 'type', 'users', 'actions', 'discount'] as $k) {
            $page->assertSee('sort='.$k.'&amp;dir=asc', false);
        }
        $this->get($url(['sort' => 'name', 'dir' => 'asc']))->assertOk()->assertSee('aria-sort="ascending"', false)->assertSeeInOrder(['أ مراجع', 'ي مدير شامل']);
        $this->get($url(['sort' => 'name', 'dir' => 'desc']))->assertOk()->assertSee('aria-sort="descending"', false)->assertSee('sort=name&amp;dir=asc', false)->assertSeeInOrder(['ي مدير شامل', 'أ مراجع']);
        $this->get($url(['sort' => 'actions', 'dir' => 'desc']))->assertOk()->assertSeeInOrder(['ي مدير شامل', 'أ مراجع']);
        $this->get($url(['sort' => 'actions', 'dir' => 'asc']))->assertOk()->assertSeeInOrder(['أ مراجع', 'ي مدير شامل']);
        $this->get($url(['sort' => 'bogus']))->assertOk()->assertDontSee('aria-sort', false);
    }

    public function test_owner_saves_a_custom_role_from_the_tree_editor(): void
    {
        $this->actingAs($this->owner)->get(route('roles.index'))->assertOk()->assertSee('data-perm-tree', false)->assertSee(__('نسخ كدور خاص'))
            // جدول لا بطاقات: الأساسية أولًا ثم الخاصة
            ->assertSeeInOrder(['<table class="table">', 'الدور', 'النوع', 'المستخدمون', 'الإجراءات المسموحة', 'حد الخصم', 'الأقسام المتاحة', 'data-role-row'], false);

        $this->actingAs($this->owner)->post(route('roles.store'), ['name' => 'مراجع مشتريات', 'permissions' => ['purchases.view', 'purchases.print', 'purchase-orders.view']])
            ->assertSessionHasNoErrors();
        $role = Role::where('name', 'مراجع مشتريات')->firstOrFail();
        $this->assertFalse($role->is_system);
        $this->assertContains('purchases.print', $role->permissions);
        $this->assertContains('purchase', $role->permissions);

        $this->actingAs($this->owner)->put(route('roles.update', $role), ['name' => 'مراجع مشتريات', 'permissions' => ['purchases.view']])->assertSessionHasNoErrors();
        $this->assertNotContains('purchases.print', $role->fresh()->permissions);

        $this->actingAs($this->owner)->post(route('roles.store'), ['name' => 'خطأ', 'permissions' => ['purchases.fly']])->assertSessionHasErrors('permissions.0');

        $this->actingAs($this->owner)->delete(route('roles.destroy', $role))->assertSessionHasNoErrors();
        $this->assertNull($role->fresh());
    }

    public function test_system_roles_are_locked_and_a_role_with_users_is_not_deleted(): void
    {
        $cashier = Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'كاشير'])->firstOrFail();
        $before = $cashier->permissions;
        $this->actingAs($this->owner)->put(route('roles.update', $cashier), ['name' => 'كاشير', 'permissions' => ['pos.view']])->assertSessionHas('error');
        $this->assertSame($before, $cashier->fresh()->permissions);
        $this->actingAs($this->owner)->delete(route('roles.destroy', $cashier))->assertSessionHas('error');
        $this->assertNotNull($cashier->fresh());

        $custom = $this->userWith(Permissions::compile(['pos.view']), 'دور عليه مستخدم')->roleModel;
        $this->actingAs($this->owner)->delete(route('roles.destroy', $custom))->assertSessionHas('error');
        $this->assertNotNull($custom->fresh());
    }

    public function test_role_editor_needs_the_roles_page(): void
    {
        $user = $this->userWith(Permissions::compile(['users.view']));
        $this->actingAs($user)->get(route('users.index'))->assertOk();
        $this->actingAs($user)->get(route('roles.index'))->assertForbidden();
        $this->actingAs($user)->post(route('roles.store'), ['name' => 'x'])->assertForbidden();
    }
}
