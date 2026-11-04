<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Address>
 */
class AddressFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'line1' => fake()->buildingNumber().' '.fake()->randomElement(['Rose St', 'King William Rd', 'The Parade', 'Beach Rd', 'Prospect Rd']),
            'suburb' => fake()->randomElement(['Norwood', 'Glenelg', 'Prospect', 'Unley', 'Henley Beach']),
            'postcode' => fake()->numerify('50##'),
            'state' => 'SA',
        ];
    }
}
