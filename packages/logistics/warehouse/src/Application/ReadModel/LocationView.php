<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Una ubicación del maestro, en forma primitiva para listados y API.
 */
final readonly class LocationView
{
    public function __construct(
        public string $id,
        public string $nodeId,
        public string $code,
        public string $zone,
        public ?string $aisle,
        public ?string $rack,
        public ?string $bin,
        public bool $active,
    ) {}

    /**
     * @param array{id: string, node_id: string, code: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, active: bool} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['id'],
            $row['node_id'],
            $row['code'],
            $row['zone'],
            $row['aisle'],
            $row['rack'],
            $row['bin'],
            $row['active'],
        );
    }

    /**
     * @return array{id: string, node_id: string, code: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, active: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'node_id' => $this->nodeId,
            'code' => $this->code,
            'zone' => $this->zone,
            'aisle' => $this->aisle,
            'rack' => $this->rack,
            'bin' => $this->bin,
            'active' => $this->active,
        ];
    }
}
