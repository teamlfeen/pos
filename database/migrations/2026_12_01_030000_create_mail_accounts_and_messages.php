<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * بريد المنشأة أو الفرع (TAS-2689): حساب SMTP للإرسال وIMAP للاستقبال، وسجل الرسائل الصادرة والواردة
     * مربوطًا بالعميل أو المورد والمستند (الفاتورة، عرض السعر، أمر الشراء، كشف الحساب).
     */
    public function up(): void
    {
        Schema::create('mail_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // فارغ = بريد المنشأة الافتراضي
            $t->string('provider', 20)->default('smtp'); // smtp | gmail | microsoft | zoho …: قالب الإعداد فقط
            $t->string('from_name', 120);
            $t->string('from_address', 190);
            $t->string('reply_to', 190)->nullable();
            $t->string('smtp_host', 190);
            $t->unsignedSmallInteger('smtp_port')->default(587);
            $t->string('smtp_encryption', 10)->default('tls'); // ssl | tls | none
            $t->string('username', 190);
            $t->text('secret'); // كلمة المرور أو كلمة مرور التطبيق، مشفرة
            $t->boolean('imap_enabled')->default(false);
            $t->string('imap_host', 190)->nullable();
            $t->unsignedSmallInteger('imap_port')->default(993);
            $t->string('imap_encryption', 10)->default('ssl');
            $t->string('imap_scope', 10)->default('related'); // related = الردود ورسائل العملاء والموردين فقط | all
            $t->unsignedBigInteger('imap_uidvalidity')->nullable();
            $t->unsignedBigInteger('imap_last_uid')->default(0);
            $t->text('signature')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status', 12)->default('untested'); // untested | ok | error
            $t->text('last_error')->nullable();
            $t->timestamp('tested_at')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'branch_id']);
        });

        Schema::create('mail_messages', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('mail_account_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('thread_id')->nullable()->index(); // أول رسالة في السلسلة
            $t->string('direction', 3); // out | in
            $t->string('status', 10); // queued | sent | failed | received
            $t->string('kind', 20)->default('other'); // invoice | quotation | purchase_order | statement | reply | test | other
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->nullableMorphs('document');
            $t->string('from_address', 190)->nullable();
            $t->string('from_name', 190)->nullable();
            $t->json('recipients');
            $t->json('cc')->nullable();
            $t->string('subject', 255);
            $t->longText('body');
            $t->json('attachments')->nullable(); // الصادر: [{type,id,name}] تُولَّد عند الإرسال، والوارد: [{name,size,path}]
            $t->string('message_id', 255)->nullable()->index();
            $t->string('in_reply_to', 255)->nullable();
            $t->text('reference_ids')->nullable();
            $t->text('error')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->boolean('automatic')->default(false);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'direction', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_messages');
        Schema::dropIfExists('mail_accounts');
    }
};
