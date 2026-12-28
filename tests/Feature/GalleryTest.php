<?php

use App\Mail\GalleryLoginLink;
use App\Models\Gallery;
use App\Models\GalleryItem;
use App\Models\GalleryVisitor;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Storage::fake('local');
    $this->withoutVite();
    $this->gallery = Gallery::create(['title' => 'Asha & Tom', 'is_published' => true]);
});

function photoBytes(int $width = 1200, int $height = 800): string
{
    // Held in a variable because the file is deleted along with the object.
    $file = UploadedFile::fake()->image('photo.jpg', $width, $height);

    return file_get_contents($file->getRealPath());
}

function videoBytes(): string
{
    return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 200);
}

/** Send one piece of a file as the logged in user. */
function sendPiece(Gallery $gallery, string $name, string $piece, array $fields = [])
{
    return test()->post("/galleries/{$gallery->id}/uploads", [
        'upload_id' => (string) Str::uuid(),
        'name' => $name,
        'size' => strlen($piece),
        'offset' => 0,
        'chunk' => UploadedFile::fake()->createWithContent('chunk', $piece),
        ...$fields,
    ], ['Accept' => 'application/json']);
}

function uploadTo(Gallery $gallery, string $name, ?string $bytes = null, ?int $chapterId = null): GalleryItem
{
    test()->actingAs(User::factory()->create());
    sendPiece($gallery, $name, $bytes ?? photoBytes(), ['chapter_id' => $chapterId])->assertCreated();
    auth('web')->logout();

    return $gallery->items()->latest('id')->first();
}

function signInVisitor(string $email = 'guest@example.com'): GalleryVisitor
{
    $visitor = GalleryVisitor::create(['email' => $email]);
    test()->actingAs($visitor, 'visitor');
    auth()->shouldUse('web');

    return $visitor;
}

test('managing galleries requires a dashboard login', function () {
    $this->get('/galleries')->assertRedirect('/login');
    $this->get("/galleries/{$this->gallery->id}")->assertRedirect('/login');
    $this->post('/galleries', ['title' => 'X'])->assertRedirect('/login');
    sendPiece($this->gallery, 'a.jpg', photoBytes())->assertUnauthorized();
});

test('a gallery visitor cannot reach the dashboard', function () {
    signInVisitor();

    $this->get('/galleries')->assertRedirect('/login');
    $this->get('/dashboard')->assertRedirect('/login');
});

test('a new gallery is a draft with an unguessable link', function () {
    $this->actingAs(User::factory()->create())
        ->post('/galleries', ['title' => 'Harvest Day', 'event_date' => '2026-12-01'])
        ->assertRedirect();

    $gallery = Gallery::where('title', 'Harvest Day')->first();
    expect($gallery->slug)->toMatch('/^harvest-day-[a-z0-9]{12}$/');

    $this->get("/g/{$gallery->slug}")->assertOk();
    auth('web')->logout();
    $this->get("/g/{$gallery->slug}")->assertNotFound();
});

test('a file sent in pieces is put back together with previews', function () {
    $this->actingAs(User::factory()->create());
    $bytes = photoBytes(3000, 1500);
    $fields = ['upload_id' => (string) Str::uuid(), 'size' => strlen($bytes)];
    [$first, $second] = str_split($bytes, (int) ceil(strlen($bytes) / 2));

    sendPiece($this->gallery, 'IMG_1.JPG', $first, $fields)->assertOk()->assertJson(['done' => false]);

    // A repeated piece is refused, and the reply says where to carry on from.
    sendPiece($this->gallery, 'IMG_1.JPG', $first, $fields)->assertConflict()->assertJson(['received' => strlen($first)]);

    $last = [...$fields, 'offset' => strlen($first)];
    sendPiece($this->gallery, 'IMG_1.JPG', $second, $last)->assertCreated()->assertJson(['done' => true]);
    sendPiece($this->gallery, 'IMG_1.JPG', $second, $last)->assertOk()->assertJson(['done' => true]);

    $item = $this->gallery->items()->sole();
    expect($item->only(['type', 'original_name', 'width', 'height']))
        ->toBe(['type' => 'photo', 'original_name' => 'IMG_1.JPG', 'width' => 2048, 'height' => 1024]);

    $disk = Storage::disk('local');
    expect($disk->get($item->originalPath()))->toBe($bytes)
        ->and(getimagesize($disk->path("{$item->directory()}/thumb.jpg"))[0])->toBe(800)
        ->and($disk->files("gallery-uploads/{$this->gallery->id}"))->toBeEmpty();
});

test('previews follow the camera orientation', function () {
    $this->actingAs(User::factory()->create());

    // An EXIF block holding only Orientation = 6 (turned a quarter clockwise).
    $tiff = "II*\x00\x08\x00\x00\x00\x01\x00\x12\x01\x03\x00\x01\x00\x00\x00\x06\x00\x00\x00\x00\x00\x00\x00";
    $exif = "Exif\x00\x00".$tiff;
    $bytes = "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr(photoBytes(600, 400), 2);

    sendPiece($this->gallery, 'portrait.jpg', $bytes)->assertCreated();

    expect($this->gallery->items()->sole()->only(['width', 'height']))->toBe(['width' => 400, 'height' => 600]);
});

test('files that are not photos or videos are refused whatever their name', function () {
    $this->actingAs(User::factory()->create());

    sendPiece($this->gallery, 'photo.jpg', '<?php echo "hello";')->assertUnprocessable();
    sendPiece($this->gallery, 'photo.jpg', "\xFF\xD8\xFF\xE0 not really a photo")->assertUnprocessable();
    sendPiece($this->gallery, 'drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')->assertUnprocessable();

    expect($this->gallery->items()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('a piece that runs past the stated size is refused', function () {
    $this->actingAs(User::factory()->create());

    sendPiece($this->gallery, 'a.jpg', photoBytes(), ['size' => 10])->assertConflict();
    expect($this->gallery->items()->count())->toBe(0);
});

test('chapters group items in order and removing one keeps its items', function () {
    $this->actingAs(User::factory()->create());
    $base = "/galleries/{$this->gallery->id}";

    $this->post("{$base}/chapters", ['title' => 'Ceremony']);
    $this->post("{$base}/chapters", ['title' => 'Reception']);
    [$ceremony, $reception] = $this->gallery->chapters()->get()->all();
    $this->patch("{$base}/chapters/order", ['chapters' => [$reception->id, $ceremony->id]]);

    uploadTo($this->gallery, 'IMG_10.jpg', chapterId: $ceremony->id);
    $moved = uploadTo($this->gallery, 'IMG_9.jpg');
    $this->actingAs(User::factory()->create());
    $this->patch("{$base}/items", ['items' => [$moved->id], 'chapter_id' => $ceremony->id])->assertSessionHasNoErrors();

    $this->get("/g/{$this->gallery->slug}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('galleries/Public')
        ->has('sections', 1)
        ->where('sections.0.title', 'Ceremony')
        ->where('sections.0.items.0.name', 'IMG_9.jpg')
        ->where('sections.0.items.1.name', 'IMG_10.jpg'));

    $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sections.1.title', 'Reception')
        ->where('sections.2.title', 'Ceremony'));

    $this->delete("{$base}/chapters/{$ceremony->id}");
    expect($this->gallery->items()->whereNull('gallery_chapter_id')->count())->toBe(2);
});

test('one gallery cannot touch the chapters or items of another', function () {
    $other = Gallery::create(['title' => 'Other', 'is_published' => true]);
    $chapter = $other->chapters()->create(['title' => 'Theirs']);
    $item = uploadTo($other, 'theirs.jpg');
    $base = "/galleries/{$this->gallery->id}";

    $this->get("/g/{$this->gallery->slug}/media/{$item->id}/preview")->assertNotFound();

    $this->actingAs(User::factory()->create());
    $this->get("/g/{$this->gallery->slug}/download/{$item->id}")->assertNotFound();
    $this->delete("{$base}/chapters/{$chapter->id}")->assertNotFound();
    $this->delete("{$base}/items", ['items' => [$item->id]]);
    sendPiece($this->gallery, 'a.jpg', photoBytes(), ['chapter_id' => $chapter->id])->assertUnprocessable();

    expect($item->fresh())->not->toBeNull();
});

test('anyone with the link can view, but originals need a sign-in', function () {
    $photo = uploadTo($this->gallery, 'one.jpg');
    $video = uploadTo($this->gallery, 'clip.mp4', videoBytes());
    $base = "/g/{$this->gallery->slug}";

    $this->get($base)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canDownload', false)->has('sections.0.items', 2));
    $this->get("{$base}/media/{$photo->id}/thumb")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get("{$base}/media/{$photo->id}/preview")->assertOk();
    $this->get("{$base}/media/{$photo->id}/video")->assertNotFound();
    $this->get("{$base}/media/{$video->id}/video", ['Range' => 'bytes=0-9'])
        ->assertStatus(206)->assertHeader('Content-Type', 'video/mp4')->assertHeader('Content-Length', '10');

    $this->get("{$base}/download/{$photo->id}")->assertRedirect("{$base}?signin=1");
    $this->get("{$base}/download")->assertRedirect("{$base}?signin=1");
});

test('opening the emailed link confirms the address and allows downloads', function () {
    Mail::fake();
    $photo = uploadTo($this->gallery, 'Ünique 100%.jpg');
    $base = "/g/{$this->gallery->slug}";

    $this->from($base)->post("{$base}/sign-in", ['email' => 'Guest@Example.com'])->assertRedirect($base);

    $url = null;
    Mail::assertSent(GalleryLoginLink::class, function (GalleryLoginLink $mail) use (&$url) {
        $url = $mail->url;
        $mail->assertSeeInHtml('Asha');

        return $mail->hasTo('guest@example.com');
    });

    $visitor = GalleryVisitor::sole();
    expect($visitor->email_verified_at)->toBeNull();

    $this->get($url)->assertRedirect($base);
    $this->assertAuthenticatedAs($visitor, 'visitor');
    $this->assertGuest('web');
    expect($visitor->fresh()->email_verified_at)->not->toBeNull();

    $this->get("{$base}/download/{$photo->id}")->assertOk()->assertDownload();

    $this->post("{$base}/sign-out");
    $this->get("{$base}/download/{$photo->id}")->assertRedirect("{$base}?signin=1");
});

test('an expired or altered link does not sign anyone in', function () {
    $visitor = GalleryVisitor::create(['email' => 'a@example.com']);
    $other = GalleryVisitor::create(['email' => 'b@example.com']);
    $url = URL::temporarySignedRoute('gallery.verify', now()->addHour(), [$this->gallery, $visitor]);
    $expected = "/g/{$this->gallery->slug}?signin=1";

    $this->get(str_replace("/verify/{$visitor->id}?", "/verify/{$other->id}?", $url))->assertRedirect($expected);
    $this->assertGuest('visitor');

    $this->travel(61)->minutes();
    $this->get($url)->assertRedirect($expected);
    $this->assertGuest('visitor');
});

test('sign-in emails to one address are limited', function () {
    Mail::fake();

    foreach (range(1, 3) as $ignored) {
        $this->post("/g/{$this->gallery->slug}/sign-in", ['email' => 'a@example.com'])->assertSessionHasNoErrors();
    }
    $this->post("/g/{$this->gallery->slug}/sign-in", ['email' => 'A@example.com'])->assertSessionHasErrors('email');

    Mail::assertSentCount(3);
});

test('the zip has a folder for each chapter and keeps files with the same name', function () {
    $chapter = $this->gallery->chapters()->create(['title' => 'Speeches/Toasts', 'position' => 1]);
    $bytes = photoBytes();
    uploadTo($this->gallery, 'a.jpg', $bytes);
    uploadTo($this->gallery, 'A.jpg');
    uploadTo($this->gallery, 'a.jpg', chapterId: $chapter->id);
    signInVisitor();

    $names = function (string $url) use (&$zip) {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $this->get($url)->assertOk()->streamedContent());
        $zip = new ZipArchive;
        expect($zip->open($path, ZipArchive::CHECKCONS))->toBeTrue();
        $list = array_map(fn ($index) => $zip->getNameIndex($index), range(0, $zip->numFiles - 1));
        $first = $zip->getFromIndex(0);
        $zip->close();
        unlink($path);

        return [$list, $first];
    };

    [$all, $first] = $names("/g/{$this->gallery->slug}/download");
    expect($all)->toBe(['a.jpg', 'A (2).jpg', '01 Speeches Toasts/a.jpg'])->and($first)->toBe($bytes);

    [$one] = $names("/g/{$this->gallery->slug}/download?chapter={$chapter->id}");
    expect($one)->toBe(['a.jpg']);

    $this->get("/g/{$this->gallery->slug}/download?chapter=999")->assertNotFound();
});

test('deleting items and galleries deletes their files', function () {
    $first = uploadTo($this->gallery, 'a.jpg');
    uploadTo($this->gallery, 'b.jpg');
    $this->actingAs(User::factory()->create());

    $this->delete("/galleries/{$this->gallery->id}/items", ['items' => [$first->id]]);
    expect(Storage::disk('local')->exists($first->originalPath()))->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toHaveCount(3);

    $this->delete("/galleries/{$this->gallery->id}")->assertRedirect('/galleries');
    expect(Storage::disk('local')->allFiles())->toBeEmpty()->and(GalleryItem::count())->toBe(0);
});
