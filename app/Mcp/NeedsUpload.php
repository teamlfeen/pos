<?php

namespace App\Mcp;

use RuntimeException;

/**
 * لم يصل ملف يمكن قراءته: ChatGPT بقائمة أدوات قديمة يرسل مسار ملف من بيئته (sandbox:/mnt/data/…) أو لا يرسل شيئًا،
 * أو Base64 مقطوعًا. يُلتقط في Tools::call فيُعاد رابط رفع يُطبَّق ما يُرفع فيه تلقائيًا.
 */
final class NeedsUpload extends RuntimeException {}
