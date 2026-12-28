<?php

use App\Models\User;
use App\Models\WebContent;
use App\Models\WebMedia;

beforeEach(function () {
    $this->content = WebContent::forceCreate(['page' => 'home', 'section' => 'intro', 'content' => 'old']);
    $this->media = WebMedia::create(['page' => 'home', 'section' => 'hero', 'link' => 'old.jpg', 'type' => 'image']);
});

test('editing the website requires a login', function () {
    $before = $this->content->fresh()->content;

    $this->post('/web-content', ['id' => $this->content->id, 'content' => 'changed'])->assertRedirect('/login');
    $this->post('/web-media/update', ['id' => $this->media->id, 'content' => 'new.jpg'])->assertRedirect('/login');
    $this->post('/web-media/add', ['content_section' => 'hero', 'content' => 'new.jpg'])->assertRedirect('/login');

    expect($this->content->fresh()->content)->toBe($before)
        ->and(WebMedia::pluck('link')->all())->toBe(['old.jpg']);
});

test('logged in users can edit the website', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/web-content', ['id' => $this->content->id, 'content' => 'changed'])->assertRedirect('/web-content');
    $this->post('/web-media/update', ['id' => $this->media->id, 'content' => 'new.jpg'])->assertRedirect('/web-media');
    $this->post('/web-media/add', ['content_section' => 'hero', 'content' => 'extra.jpg'])->assertRedirect('/web-media');

    expect($this->content->fresh()->content)->toBe('changed')
        ->and(WebMedia::pluck('link')->all())->toBe(['new.jpg', 'extra.jpg']);
});

test('the public website can still read its content', function () {
    $this->getJson('/api/web-content?page='.$this->content->page)->assertOk()->assertJsonCount(1);
    $this->getJson('/api/web-media?page=home')->assertOk()->assertJsonCount(1);
});
