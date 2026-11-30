<?php

namespace Database\Factories;

use App\Models\AddedVoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A voice ready to listen to and offer, unless a state says otherwise.
 *
 * @extends Factory<AddedVoice>
 */
class AddedVoiceFactory extends Factory
{
    protected $model = AddedVoice::class;

    public function definition(): array
    {
        return [
            'key' => AddedVoice::newKey(),
            'name' => $this->faker->unique()->lexify('Voice ????????'),
            'status' => AddedVoice::READY,
            'take' => AddedVoice::newTake(),
            'voice_id' => $this->faker->unique()->lexify('added-id-????????'),
            'added_by' => User::factory(),
            'consented_at' => now(),
        ];
    }

    public function offered(): static
    {
        return $this->state(['offered' => true]);
    }

    /** Its first take still being made. */
    public function making(): static
    {
        return $this->state([
            'status' => AddedVoice::MAKING,
            'take' => null,
            'voice_id' => null,
            'consented_at' => null,
            'pending_take' => AddedVoice::newTake(),
            'pending_consented_at' => now(),
        ]);
    }

    /** A live take, and another ready to accept. */
    public function withReplacement(): static
    {
        return $this->state([
            'pending_take' => AddedVoice::newTake(),
            'pending_voice_id' => $this->faker->unique()->lexify('pending-id-????????'),
            'pending_consented_at' => now(),
        ]);
    }
}
