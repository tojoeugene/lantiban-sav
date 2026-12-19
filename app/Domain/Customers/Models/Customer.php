<?php

namespace App\Domain\Customers\Models;

use App\Domain\Telegram\Models\TelegramParticipant;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Fiche client (F12, Q50) : visible de tout utilisateur connecté ; créée,
 * modifiée et liée par les actions de `app/Domain/Customers`.
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $notes
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read int|null $participants_count
 */
#[Fillable(['name', 'email', 'phone', 'notes'])]
#[UseFactory(CustomerFactory::class)]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Identités Telegram liées, par la table `customer_identities`.
     *
     * @return BelongsToMany<TelegramParticipant, $this>
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(TelegramParticipant::class, 'customer_identities', 'customer_id', 'telegram_participant_id')
            ->withTimestamps();
    }
}
