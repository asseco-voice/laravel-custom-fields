<?php

declare(strict_types=1);

namespace Asseco\CustomFields\Tests\Feature\Http\Controllers;

use Asseco\CustomFields\App\Contracts\CustomField;
use Asseco\CustomFields\App\Contracts\PlainType;
use Asseco\CustomFields\App\Contracts\RemoteType;
use Asseco\CustomFields\Tests\TestCase;
use Illuminate\Support\Facades\Http;

class RemoteCustomFieldControllerTest extends TestCase
{
    protected CustomField $customField;
    protected PlainType $plainType;
    protected RemoteType $remoteType;

    public function setUp(): void
    {
        parent::setUp();

        $this->customField = app(CustomField::class);
        $this->plainType = app(PlainType::class);
        $this->remoteType = app(RemoteType::class);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function returns_only_remote_custom_fields()
    {
        $this
            ->getJson(route('custom-field.remote.index'))
            ->assertJsonCount(0);

        $remoteType = $this->remoteType::factory()->create([
            'plain_type_id' => $this->plainType::query()->where('name', 'string')->first()->id,
        ]);

        $this->customField::factory()->create([
            'selectable_type' => get_class($this->remoteType),
            'selectable_id' => $remoteType->id,
        ]);

        $this->customField::factory()->count(5)->create();

        $this
            ->getJson(route('custom-field.remote.index'))
            ->assertJsonCount(1);

        $this->assertCount(6, $this->customField::all());
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function rejects_creating_remote_custom_field_with_invalid_name()
    {
        $request = $this->customField::factory()->make([
            'name' => 'invalid name',
        ])->toArray();

        $this
            ->postJson(route('custom-field.remote.store'), $request)
            ->assertStatus(422);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function rejects_creating_remote_custom_field_without_remote_parameters()
    {
        $request = $this->customField::factory()->make()->toArray();

        $this
            ->postJson(route('custom-field.remote.store'), $request)
            ->assertStatus(422);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function creates_remote_custom_field()
    {
        $request = $this->customField::factory()->make()->toArray();

        $request['remote'] = $this->remoteType::factory()->make([
            'plain_type_id' => $this->plainType::query()->where('name', 'string')->first()->id,
            'body' => [],
            'mappings' => [],
        ])->toArray();

        $this
            ->postJson(route('custom-field.remote.store'), $request)
            ->assertJsonFragment([
                'name' => $request['name'],
            ]);

        $this->assertCount(1, $this->customField::all());
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function resolves_single_object_returned_by_crud_get_when_data_path_is_set()
    {
        $remoteType = $this->createUsersRemoteType();

        Http::fake([
            'remote.test/users/u-1' => Http::response(['id' => 'u-1', 'display-name' => 'Jane Doe']),
        ]);

        $this
            ->getJson(route('custom-field.remote.resolveByIdentifierValue', [$remoteType->id, 'u-1']))
            ->assertOk()
            ->assertExactJson(['id' => 'u-1', 'name' => 'Jane Doe']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function resolves_item_from_list_under_data_path()
    {
        $remoteType = $this->createUsersRemoteType();

        Http::fake([
            'remote.test/users/u-2' => Http::response(['items' => [
                ['id' => 'u-1', 'display-name' => 'Jane Doe'],
                ['id' => 'u-2', 'display-name' => 'John Doe'],
            ]]),
        ]);

        $this
            ->getJson(route('custom-field.remote.resolveByIdentifierValue', [$remoteType->id, 'u-2']))
            ->assertOk()
            ->assertExactJson(['id' => 'u-2', 'name' => 'John Doe']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function returns_empty_response_when_remote_returns_no_data()
    {
        $remoteType = $this->createUsersRemoteType();

        Http::fake([
            'remote.test/users/u-3' => Http::response('', 200),
        ]);

        $response = $this
            ->getJson(route('custom-field.remote.resolveByIdentifierValue', [$remoteType->id, 'u-3']))
            ->assertOk();

        $this->assertSame('{}', $response->getContent());
    }

    private function createUsersRemoteType(): RemoteType
    {
        return $this->remoteType::factory()->create([
            'plain_type_id' => $this->plainType::query()->where('name', 'string')->first()->id,
            'url' => 'http://remote.test/users',
            'method' => 'GET',
            'body' => null,
            'data_path' => 'items',
            'identifier_property' => 'id',
            'mappings' => ['display-name' => 'name'],
        ]);
    }
}
