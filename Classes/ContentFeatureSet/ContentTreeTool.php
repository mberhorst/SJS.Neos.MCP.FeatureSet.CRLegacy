<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\ContentFeatureSet;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\ContentFeatureSet\ContentTreeTool\ContentTreeNode;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class ContentTreeTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'content_tree',
            description: 'Returns the content tree of a page node',
            inputSchema: new ObjectSchema(properties: [
                'node_address' => (new ObjectSchema(
                    description: 'The node_address returned from other tools',
                    properties: [
                        'nodeIdentifier' => new StringSchema(description: 'UUID identifier of the node'),
                        'workspaceName' => new StringSchema(description: 'Workspace name'),
                        'dimensions' => new ObjectSchema(description: 'Dimension values'),
                        'path' => new StringSchema(description: 'Absolute node path'),
                    ]
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Content Tree',
                readOnlyHint: true
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $nodeAddress = $this->retrieveNodeAddress($input);
        $node = $this->getNodeByAddress($nodeAddress);

        $treeNode = $this->nodeToContentTreeNode($node);

        return Content::structuredWithFallback($treeNode->toArray());
    }

    private function nodeToContentTreeNode(NodeInterface $node): ContentTreeNode
    {
        $children = [];
        foreach ($node->getChildNodes('Neos.Neos:ContentCollection') as $childCollection) {
            foreach ($childCollection->getChildNodes() as $contentNode) {
                $childName = $contentNode->getName() ?? '_unnamed_' . \substr($contentNode->getIdentifier(), 0, 8);
                $children[$childName] = $this->nodeToContentTreeNode($contentNode);
            }
        }

        // Also include direct content children if any
        foreach ($node->getChildNodes() as $childNode) {
            $nodeType = $childNode->getNodeType();
            if ($nodeType->isOfType('Neos.Neos:ContentCollection') || $nodeType->isOfType('Neos.Neos:Document')) {
                continue;
            }
            $childName = $childNode->getName() ?? '_unnamed_' . \substr($childNode->getIdentifier(), 0, 8);
            $children[$childName] = $this->nodeToContentTreeNode($childNode);
        }

        $properties = [];
        foreach ($node->getProperties() as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $properties[$key] = $value->format(\DateTimeInterface::ATOM);
            } elseif (\is_object($value)) {
                $properties[$key] = '(object)';
            } else {
                $properties[$key] = $value;
            }
        }

        return new ContentTreeNode(
            nodeIdentifier: $node->getIdentifier(),
            nodeAddress: $this->buildNodeAddress($node),
            name: $node->getName() ?? '',
            nodeTypeName: $node->getNodeType()->getName(),
            properties: $properties,
            children: $children,
        );
    }
}
