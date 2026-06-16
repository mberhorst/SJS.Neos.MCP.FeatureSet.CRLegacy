<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\ContentFeatureSet;

use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Tool\AbstractAddNodeTool;

class AddContentTool extends AbstractAddNodeTool implements ToolConstructor
{
    protected string $requiredNodeTypeName = 'Neos.Neos:Content';

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'add_content',
            description: 'Adds a new content node as a child of a given parent node.',
            inputSchema: self::createInputSchema(),
            annotations: new Annotations(
                title: 'Add Content'
            ),
            featureSet: $featureSet
        );
    }
}
