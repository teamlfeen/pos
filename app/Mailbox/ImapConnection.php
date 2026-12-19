<?php

namespace App\Mailbox;

/** ما يحتاجه الاستقبال من خادم IMAP (والاختبارات تستبدله بخادم وهمي) */
interface ImapConnection
{
    public function connect(string $username, string $password): void;

    /** @return array{uidvalidity: int, exists: int} */
    public function selectInbox(): array;

    /** @return list<int> */
    public function search(string $criteria): array;

    public function fetch(int $uid, int $max = 15_000_000): ?string;

    public function logout(): void;
}
