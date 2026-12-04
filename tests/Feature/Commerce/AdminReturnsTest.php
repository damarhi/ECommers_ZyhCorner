<?php

namespace Tests\Feature\Commerce;

use App\Models\Retur;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AdminReturnsTest extends CommerceTestCase
{
    private function payload(array $changes = []): array
    {
        return array_merge(['customer_name' => 'Budi Santoso', 'order_id' => '#RETURN-1', 'product_name' => 'Brownies', 'reason' => 'Crushed packaging', 'return_date' => now()->toDateString(), 'status' => 'New'], $changes);
    }

    public function test_staff_creates_replaces_photo_updates_notes_and_deletes_return(): void
    {
        $this->actingAs($this->staff())->post(route('returs.store'), $this->payload(['photo' => UploadedFile::fake()->image('first.png')]))->assertRedirect(route('returs.index'));
        $retur = Retur::sole();
        $oldPath = substr($retur->return_photo, 8);
        Storage::disk('public')->assertExists($oldPath);
        $this->put(route('returs.update', $retur), ['status' => 'Rejected', 'catatan_admin' => 'Outside policy', 'foto_retur' => UploadedFile::fake()->image('replacement.png')])->assertRedirect(route('returs.index'));
        $retur->refresh();
        $this->assertSame('Rejected', $retur->status);
        $this->assertSame('Outside policy', $retur->admin_notes);
        $this->assertSame('Budi Santoso', $retur->customer_name);
        $this->assertSame('Brownies', $retur->product_name);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists(substr($retur->return_photo, 8));
        $this->delete(route('returs.destroy', $retur))->assertRedirect(route('returs.index'));
        $this->assertDatabaseCount('retur', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_list_counts_filters_search_and_status_update_preserve_history(): void
    {
        $first = Retur::create($this->payload());
        $second = Retur::create($this->payload(['customer_name' => 'Siti Aminah', 'order_id' => '#OTHER-2', 'product_name' => 'Lapis Legit', 'reason' => 'Wrong size', 'status' => 'Done']));
        $this->actingAs($this->staff())->get(route('returs.index'))->assertOk()->assertSee('Budi Santoso')->assertSee('Siti Aminah')->assertViewHas('statusCounts', fn ($counts) => $counts['All'] === 2 && $counts['New'] === 1 && $counts['Done'] === 1);
        foreach (['Budi', 'RETURN-1', 'Crushed', 'Brownies'] as $search) {
            foreach ([[], ['filter' => ''], ['filter' => 'All']] as $filter) {
                $this->get(route('returs.index', array_merge(['search' => $search], $filter)))
                    ->assertOk()
                    ->assertViewHas('returns', fn ($rows) => $rows->pluck('id')->all() === [$first->id])
                    ->assertDontSee('name="filter"', false);
            }
        }
        $this->get(route('returs.index', ['filter' => 'Done']))->assertOk()->assertViewHas('returns', fn ($rows) => $rows->pluck('id')->all() === [$second->id]);
        $this->get(route('returs.index', ['status' => ['New'], 'search' => 'Budi']))->assertOk()->assertViewHas('returns', fn ($rows) => $rows->pluck('id')->all() === [$first->id]);
        $this->get(route('returs.index', ['filter' => 'Done', 'search' => 'Budi']))->assertOk()->assertViewHas('returns', fn ($rows) => $rows->isEmpty());
        $this->get(route('returs.index', ['filter' => 'Done', 'search' => 'Siti']))->assertOk()
            ->assertViewHas('returns', fn ($rows) => $rows->pluck('id')->all() === [$second->id])
            ->assertSee('name="filter" value="Done"', false);
        $this->get(route('returs.index', ['filter' => 'Done', 'status' => ['New', 'Accepted'], 'search' => 'Budi']))
            ->assertOk()->assertViewHas('returns', fn ($rows) => $rows->pluck('id')->all() === [$first->id]);
        foreach (['Accepted', 'Done', 'rejected'] as $status) {
            $this->patch(route('returs.update-status', $first), ['status' => $status])->assertRedirect();
            $this->assertSame(ucfirst($status), $first->fresh()->status);
        }
        $this->assertSame('Crushed packaging', $first->fresh()->reason);
        foreach (['completed' => 'Done', 'processing' => 'Processed', 'rejected' => 'Rejected'] as $input => $expected) {
            $first->status = $input;
            $first->save();
            $this->assertSame($expected, $first->fresh()->status);
        }
        $this->assertSame($first->customer_name, $first->customer_name);
        $this->assertSame($first->order_id, $first->order_number);
        $this->assertSame($first->reason, $first->reason);
        $this->assertSame($first->status, $first->return_status);
    }

    public function test_return_search_and_status_filters_survive_pagination_and_reset(): void
    {
        $matchingIds = [];
        for ($i = 0; $i < 12; $i++) {
            $matchingIds[] = Retur::create($this->payload(['order_id' => '#PAGE-' . $i, 'status' => $i % 2 ? 'Accepted' : 'New']))->id;
        }
        Retur::create($this->payload(['customer_name' => 'Other customer', 'order_id' => '#EXCLUDED', 'status' => 'Done']));
        $this->actingAs($this->staff());

        foreach ([['filter' => ''], ['filter' => 'All'], ['filter' => 'Done', 'status' => ['New', 'Accepted']]] as $filter) {
            $query = array_merge(['search' => 'Budi'], $filter);
            $response = $this->get(route('returs.index', $query))->assertOk();
            $rows = $response->viewData('returns');
            $this->assertSame(12, $rows->total());
            $nextUrl = $rows->nextPageUrl();
            parse_str(parse_url($nextUrl, PHP_URL_QUERY), $nextQuery);
            $expectedQuery = array_filter($query, fn ($value) => $value !== '');
            $this->assertSame(array_merge($expectedQuery, ['page' => '2']), $nextQuery);
            $nextRows = $this->get($nextUrl)->assertOk()->viewData('returns');
            $actualIds = array_merge($rows->pluck('id')->all(), $nextRows->pluck('id')->all());
            $this->assertEqualsCanonicalizing($matchingIds, $actualIds);
            $this->get(route('returs.index', $query))->assertOk()->assertViewHas('returns', fn ($reloaded) => $reloaded->pluck('id')->all() === $rows->pluck('id')->all());
        }

        $this->get(route('returs.index'))->assertOk()->assertViewHas('returns', fn ($rows) => $rows->total() === 13);
        $this->assertDatabaseCount('retur', 13);
    }

    public function test_validation_and_bulk_delete_are_atomic_and_leave_unselected_record(): void
    {
        $first = Retur::create($this->payload());
        $second = Retur::create($this->payload(['order_id' => '#KEEP']));
        $this->actingAs($this->staff())->postJson(route('returs.store'), [])->assertUnprocessable();
        $this->patchJson(route('returs.update-status', $first), ['status' => 'Unknown'])->assertUnprocessable();
        $this->putJson(route('returs.update', $first), ['status' => 'Accepted', 'catatan_admin' => str_repeat('x', 2001)])->assertUnprocessable();
        $this->postJson(route('returs.bulk-delete'), ['ids' => [$first->id, 99999]])->assertUnprocessable();
        $this->assertSame('New', $first->fresh()->status);
        $this->assertDatabaseCount('retur', 2);
        $this->post(route('returs.bulk-delete'), ['ids' => [$first->id]])->assertRedirect(route('returs.index'));
        $this->assertDatabaseMissing('retur', ['id' => $first->id]);
        $this->assertDatabaseHas('retur', ['id' => $second->id]);
    }

    public function test_export_contains_return_values_and_escapes_formula_cells(): void
    {
        Retur::create($this->payload(['customer_name' => '=SUM(1)', 'reason' => 'Crushed; box']));
        $response = $this->actingAs($this->staff())->get(route('export.returs'))->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString("'=SUM(1)", $content);
        $this->assertStringContainsString('#RETURN-1', $content);
        $this->assertStringContainsString('Crushed; box', $content);
        $this->assertStringContainsString('Brownies', $content);
    }
}
