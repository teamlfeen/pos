<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['establishment_id', 'name', 'email', 'phone', 'role', 'is_active', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = [
        'owner' => 'مالك',
        'manager' => 'مدير فرع',
        'cashier' => 'كاشير',
        'storekeeper' => 'أمين مستودع',
        'employee' => 'موظف',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withPivot('role');
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    /** الفروع اللي يشتغل عليها: المالك كل فروع المنشأة، والباقي حسب الربط */
    public function branchIds(): Collection
    {
        return $this->isOwner()
            ? Branch::where('establishment_id', $this->establishment_id)->pluck('id')
            : $this->branches()->pluck('branches.id');
    }

    public function canAccessBranch(?int $branchId): bool
    {
        return $branchId !== null && $this->branchIds()->contains($branchId);
    }
}
