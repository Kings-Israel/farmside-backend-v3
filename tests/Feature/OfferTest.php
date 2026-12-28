<?php

use App\Models\Booking;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-12-15 12:00:00');
});

function offerFields(array $fields = []): array
{
    return ['title' => 'Festive offer', 'is_active' => true, 'is_featured' => false, ...$fields];
}

test('the api lists only live offers, featured first', function () {
    Offer::create(offerFields(['title' => 'Always']));
    Offer::create(offerFields(['title' => 'First day', 'starts_on' => '2026-12-15']));
    Offer::create(offerFields(['title' => 'Last day', 'ends_on' => '2026-12-15', 'is_featured' => true]));
    Offer::create(offerFields(['title' => 'Tomorrow', 'starts_on' => '2026-12-16']));
    Offer::create(offerFields(['title' => 'Yesterday', 'ends_on' => '2026-12-14']));
    Offer::create(offerFields(['title' => 'Off', 'is_active' => false]));

    $this->getJson('/api/offers')->assertOk()
        ->assertJsonPath('*.title', ['Last day', 'First day', 'Always']);

    expect(Offer::all()->mapWithKeys(fn ($offer) => [$offer->title => $offer->status()])->all())->toBe([
        'Always' => 'live', 'First day' => 'live', 'Last day' => 'live',
        'Tomorrow' => 'scheduled', 'Yesterday' => 'ended', 'Off' => 'off',
    ]);
});

test('the api gives exactly the documented fields', function () {
    Offer::create(offerFields(['discount_label' => '20% off', 'ends_on' => '2026-12-31']));

    $this->getJson('/api/offers')->assertExactJson([[
        'id' => 1,
        'title' => 'Festive offer',
        'discount_label' => '20% off',
        'description' => null,
        'terms' => null,
        'promo_code' => null,
        'button_label' => null,
        'button_url' => null,
        'image_url' => null,
        'starts_on' => null,
        'ends_on' => '2026-12-31',
        'is_featured' => false,
    ]]);
});

test('managing offers requires a login', function () {
    $offer = Offer::create(offerFields());

    $this->get('/offers')->assertRedirect('/login');
    $this->post('/offers', offerFields())->assertRedirect('/login');
    $this->post("/offers/{$offer->id}", offerFields(['title' => 'x']))->assertRedirect('/login');
    $this->delete("/offers/{$offer->id}")->assertRedirect('/login');

    expect(Offer::pluck('title')->all())->toBe(['Festive offer']);
});

test('an offer image can be added, replaced and removed', function () {
    $this->actingAs(User::factory()->create());
    $disk = Storage::disk('local');

    $this->post('/offers', offerFields(['image' => UploadedFile::fake()->image('a.png', 3000, 1000)]))->assertSessionHasNoErrors();
    $first = $this->getJson('/api/offers')->json('0.image_url');
    $this->get($first)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    $this->post('/offers/1', offerFields(['image' => UploadedFile::fake()->image('b.jpg', 300, 200)]));
    expect($this->getJson('/api/offers')->json('0.image_url'))->not->toBe($first)
        ->and($disk->allFiles())->toHaveCount(1);
    $this->get($first)->assertNotFound();

    // Saving without an image leaves it alone.
    $this->post('/offers/1', offerFields(['title' => 'Renamed']));
    expect($disk->allFiles())->toHaveCount(1);

    $this->post('/offers/1', offerFields(['remove_image' => true]));
    expect($this->getJson('/api/offers')->json('0.image_url'))->toBeNull()
        ->and($disk->allFiles())->toBeEmpty();
});

test('deleting an offer deletes its image', function () {
    $this->actingAs(User::factory()->create());
    $this->post('/offers', offerFields(['image' => UploadedFile::fake()->image('a.jpg')]));

    $this->delete('/offers/1');

    expect(Offer::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('invalid offers are refused', function (array $fields, string $error) {
    $this->actingAs(User::factory()->create())
        ->post('/offers', offerFields($fields))
        ->assertSessionHasErrors($error);

    expect(Offer::count())->toBe(0);
})->with([
    'no title' => [['title' => ''], 'title'],
    'ends before it starts' => [['starts_on' => '2026-12-20', 'ends_on' => '2026-12-19'], 'ends_on'],
    'script link' => [['button_label' => 'Go', 'button_url' => 'javascript:alert(1)'], 'button_url'],
    'button without a link' => [['button_label' => 'Go'], 'button_url'],
    'not an image' => [['image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], 'image'],
]);

test('a booking can say which offer it came from, as the handbook describes', function () {
    $this->postJson('/api/bookings', [
        'event_name' => 'Asha and Tom',
        'email' => 'asha@example.com',
        'phone_number' => '0700000000',
        'event_date' => '2027-02-14',
        'location' => 'Farmside',
        'event_type' => 'Photo Shoot',
        'event_details' => ['offer' => 'Festive offer', 'promo_code' => 'FESTIVE20'],
    ])->assertCreated();

    expect(Booking::sole()->event_details)->toBe(['offer' => 'Festive offer', 'promo_code' => 'FESTIVE20']);
});
