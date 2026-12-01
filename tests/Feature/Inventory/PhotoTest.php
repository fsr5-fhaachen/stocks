<?php

namespace Tests\Feature\Inventory;

use App\Models\Item;
use App\Models\ItemPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use League\Flysystem\UnableToRetrieveMetadata;
use Mockery;
use Tests\TestCase;

/**
 * Photos on S3 (faked), delivered by Stocks.
 */
class PhotoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(ItemPhoto::DISK);
    }

    public function test_photos_are_stored_on_s3_and_delivered_with_permission(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $item = Item::factory()->create();

        $this->actingAs($actor)->post("/inventory/items/{$item->id}/photos", ['photos' => [UploadedFile::fake()->image('beamer.jpg')]])->assertSessionHasNoErrors();

        $photo = $item->photos()->sole();
        Storage::disk(ItemPhoto::DISK)->assertExists($photo->path);
        $this->assertStringStartsWith("items/{$item->id}/", $photo->path);

        $this->actingAs($actor)->get($photo->url())->assertOk();
        $this->actingAs($this->userWithPermissions())->get($photo->url())->assertForbidden();
    }

    public function test_photos_can_be_added_when_creating_an_item(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');

        $this->actingAs($actor)->post('/inventory/items', [
            'name' => 'Beamer', 'kind' => 'single', 'condition_id' => $this->conditionId('gut'),
            'photos' => [UploadedFile::fake()->image('vorne.jpg'), UploadedFile::fake()->image('hinten.jpg')],
        ])->assertSessionHasNoErrors();

        $photos = Item::firstWhere('name', 'Beamer')->photos;
        $this->assertCount(2, $photos);
        Storage::disk(ItemPhoto::DISK)->assertExists($photos->first()->path);
    }

    public function test_no_item_is_created_when_s3_can_not_store_its_photos(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $disk = Mockery::mock(Storage::disk(ItemPhoto::DISK))->makePartial();
        $disk->shouldReceive('putFileAs')->andReturnFalse();
        Storage::set(ItemPhoto::DISK, $disk);

        $this->actingAs($actor)->post('/inventory/items', [
            'name' => 'Beamer', 'kind' => 'single', 'condition_id' => $this->conditionId('gut'),
            'photos' => [UploadedFile::fake()->image('vorne.jpg')],
        ])->assertSessionHasErrors('photos');

        $this->assertDatabaseCount('items', 0);
    }

    public function test_only_images_up_to_five_megabytes_are_accepted(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $item = Item::factory()->create();

        $this->actingAs($actor)->post("/inventory/items/{$item->id}/photos", ['photos' => [UploadedFile::fake()->create('bild.svg', 10, 'image/svg+xml')]])->assertSessionHasErrors('photos.0');
        $this->actingAs($actor)->post("/inventory/items/{$item->id}/photos", ['photos' => [UploadedFile::fake()->image('gross.jpg')->size(6000)]])->assertSessionHasErrors('photos.0');
    }

    public function test_an_item_has_at_most_five_photos(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $item = Item::factory()->create();
        $photos = array_map(fn ($i) => UploadedFile::fake()->image("foto{$i}.jpg"), range(1, 6));

        $this->actingAs($actor)->post("/inventory/items/{$item->id}/photos", ['photos' => $photos])->assertSessionHasErrors('photos');
    }

    public function test_the_preview_can_be_changed_again_and_again(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $item = Item::factory()->create();
        [$first, $second, $third] = ItemPhoto::uploadAll($item, array_map(fn ($i) => UploadedFile::fake()->image("foto{$i}.jpg"), range(1, 3)));

        // the second change used to set a negative sort, which the column does not take
        foreach ([$second, $third, $first, $third] as $photo) {
            $this->actingAs($actor)->post("/inventory/items/{$item->id}/photos/{$photo->id}/cover")->assertSessionHasNoErrors()->assertRedirect();
            $this->assertTrue($item->photos()->first()->is($photo));
        }

        $this->assertSame([$third->id, $first->id, $second->id], $item->photos()->pluck('id')->all());
        $this->assertSame([1, 2, 3], $item->photos()->pluck('sort')->all());
    }

    public function test_deleting_a_photo_deletes_the_file(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $item = Item::factory()->create();
        [$photo] = ItemPhoto::uploadAll($item, [UploadedFile::fake()->image('beamer.jpg')]);

        $this->actingAs($actor)->delete("/inventory/items/{$item->id}/photos/{$photo->id}")->assertSessionHasNoErrors();

        Storage::disk(ItemPhoto::DISK)->assertMissing($photo->path);
        $this->assertModelMissing($photo);
    }

    public function test_nothing_is_saved_when_s3_can_not_store_the_photos(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit', 'inventory.move');
        $item = Item::factory()->create();
        // a disk that stores the first file and fails on the second, as if S3 went away
        $disk = Mockery::mock(Storage::disk(ItemPhoto::DISK))->makePartial();
        $disk->shouldReceive('putFileAs')->andReturn('items/1/erstes.jpg', false);
        $disk->shouldReceive('delete')->once()->with(['items/1/erstes.jpg'])->andReturnTrue();
        Storage::set(ItemPhoto::DISK, $disk);

        $this->actingAs($actor)->post("/inventory/items/{$item->id}/photos", [
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertSessionHasErrors('photos');

        $this->assertDatabaseCount('item_photos', 0);
    }

    public function test_a_condition_change_is_not_saved_without_its_photos(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.move');
        $item = Item::factory()->create();
        $disk = Mockery::mock(Storage::disk(ItemPhoto::DISK))->makePartial();
        $disk->shouldReceive('putFileAs')->andReturnFalse();
        Storage::set(ItemPhoto::DISK, $disk);

        $this->actingAs($actor)->post("/inventory/items/{$item->id}/condition", [
            'condition_id' => $this->conditionId('defekt'), 'reason' => 'Gehäuse gebrochen', 'photos' => [UploadedFile::fake()->image('schaden.jpg')],
        ])->assertSessionHasErrors('photos');

        $this->assertDatabaseCount('item_condition_changes', 0);
        $this->assertSame('gut', $item->fresh()->condition->name);
    }

    public function test_photos_of_a_condition_change_are_not_in_the_gallery(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.move');
        $item = Item::factory()->create();

        $this->actingAs($actor)->post("/inventory/items/{$item->id}/condition", [
            'condition_id' => $this->conditionId('defekt'), 'reason' => 'Gehäuse gebrochen', 'photos' => [UploadedFile::fake()->image('schaden.jpg')],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $item->photos()->count());
        $this->assertSame(1, $item->conditionChanges()->sole()->photos()->count());
    }

    public function test_a_photo_s3_can_not_deliver_answers_404_instead_of_a_server_error(): void
    {
        $actor = $this->userWithPermissions('inventory.view');
        $item = Item::factory()->create();
        $photo = new ItemPhoto(['path' => "items/{$item->id}/weg.jpg", 'thumb_path' => "items/{$item->id}/thumbs/weg.jpg"]);
        $photo->item()->associate($item)->save();
        // S3 not reachable: every metadata call fails like the S3 adapter does
        $disk = Mockery::mock(Storage::disk(ItemPhoto::DISK))->makePartial();
        $disk->shouldReceive('mimeType', 'size')->andThrow(UnableToRetrieveMetadata::fileSize($photo->path, 'S3 nicht erreichbar'));
        Storage::set(ItemPhoto::DISK, $disk);

        $this->actingAs($actor)->get($photo->url())->assertNotFound();
        $this->actingAs($actor)->get($photo->thumbUrl())->assertNotFound();
        $this->get(URL::temporarySignedRoute('short-link.photo', now()->addHour(), $photo, absolute: false))->assertNotFound();
    }

    public function test_a_missing_photo_file_answers_404(): void
    {
        $actor = $this->userWithPermissions('inventory.view');
        $item = Item::factory()->create();
        $photo = new ItemPhoto(['path' => "items/{$item->id}/fehlt.jpg", 'thumb_path' => "items/{$item->id}/thumbs/fehlt.jpg"]);
        $photo->item()->associate($item)->save();

        $this->actingAs($actor)->get($photo->url())->assertNotFound();
    }
}
