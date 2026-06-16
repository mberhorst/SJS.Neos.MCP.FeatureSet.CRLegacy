<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\ContentFeatureSet\ContentTreeTool;

use Neos\Flow\Annotations as Flow;

#[Flow\Proxy(enabled: false)]
class ContentTreeNode implements \JsonSerializable
{
    /**
     * @param array<string,mixed> $properties
     * @param array<ContentTreeNode> $children
     */
    public function __construct(
        public readonly string $nodeIdentifier,
        public readonly array $nodeAddress,
        public readonly string $name,
        public readonly string $nodeTypeName,
        public readonly array $properties,
        public readonly array $children,
    ) {
    }

    /**
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'nodeIdentifier' => $this->nodeIdentifier,
            'nodeAddress' => $this->nodeAddress,
            'name' => $this->name,
            'nodeTypeName' => $this->nodeTypeName,
            'properties' => $this->properties,
            'children' => $this->children,
        ];
    }
}
