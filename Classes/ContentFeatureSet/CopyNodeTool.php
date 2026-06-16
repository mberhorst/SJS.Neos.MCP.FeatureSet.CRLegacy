<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\ContentFeatureSet;

use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\BooleanSchema;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class CopyNodeTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'copy_node',
            description: 'Copies a node (and optionally its children) to a new parent location. For document nodes, newTitle and newUriPathSegment are required.',
            inputSchema: new ObjectSchema(properties: [
                'sourceNodeAddress' => (new ObjectSchema(
                    description: 'The node address of the node to copy',
                    properties: [
                        'nodeIdentifier' => new StringSchema(),
                        'workspaceName' => new StringSchema(),
                        'dimensions' => new ObjectSchema(),
                        'path' => new StringSchema(),
                    ]
                ))->required(),
                'targetParentIdentifier' => (new StringSchema(
                    description: 'Node identifier of the parent where the copy should be placed'
                ))->required(),
                'newTitle' => new StringSchema(
                    description: 'REQUIRED if source is a Document — the title for the new page'
                ),
                'newUriPathSegment' => new StringSchema(
                    description: 'REQUIRED if source is a Document — the URI path segment for the new page'
                ),
                'targetWorkspace' => new StringSchema(
                    description: 'Target workspace name. Defaults to source node\'s workspace'
                ),
                'recursive' => new BooleanSchema(
                    description: 'Whether to recursively copy child nodes',
                    default: true
                ),
            ]),
            annotations: new Annotations(
                title: 'Copy Node'
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $sourceNodeAddress = $this->retrieveNodeAddress($input, 'sourceNodeAddress');
        $sourceNode = $this->getNodeByAddress($sourceNodeAddress);
        $sourceNodeType = $sourceNode->getNodeType();

        $isDocument = $sourceNodeType->isOfType('Neos.Neos:Document');

        $newTitle = $input['newTitle'] ?? null;
        $newUriPathSegment = $input['newUriPathSegment'] ?? null;

        if ($isDocument) {
            if (empty($newTitle)) {
                throw new \InvalidArgumentException('Cannot duplicate document: newTitle is required');
            }
            if (empty($newUriPathSegment)) {
                throw new \InvalidArgumentException('Cannot duplicate document: newUriPathSegment is required');
            }
        }

        $targetWorkspace = $input['targetWorkspace'] ?? $this->workspaceFromNodeAddress($sourceNodeAddress);
        $this->validateWorkspaceName($targetWorkspace);

        $targetParentIdentifier = $input['targetParentIdentifier'] ?? '';
        $targetContext = $this->createContext($targetWorkspace, $this->dimensionsFromNodeAddress($sourceNodeAddress));
        $targetParent = $targetContext->getNodeByIdentifier($targetParentIdentifier);
        if ($targetParent === null) {
            throw new \InvalidArgumentException("Target parent node not found: {$targetParentIdentifier}");
        }

        $recursive = (bool)($input['recursive'] ?? true);

        $newNodeName = $newUriPathSegment ?? $sourceNode->getName();
        if ($newNodeName === null) {
            $newNodeName = uniqid('copy-');
        }

        $copiedNode = $targetParent->createNode(
            $newNodeName,
            $sourceNodeType,
            $sourceNode->getProperties()
        );

        if ($isDocument && !empty($newTitle)) {
            $copiedNode->setProperty('title', $newTitle);
        }
        if ($isDocument && !empty($newUriPathSegment)) {
            $copiedNode->setProperty('uriPathSegment', $newUriPathSegment);
        }

        $childrenCopied = 0;
        if ($recursive) {
            $childrenCopied = $this->copyChildrenRecursively($sourceNode, $copiedNode);
        }

        $newNodeAddress = $this->buildNodeAddress($copiedNode);

        return Content::structuredWithFallback([
            'newNodeAddress' => $newNodeAddress,
            'newNodeIdentifier' => $copiedNode->getIdentifier(),
            'childrenCopied' => $childrenCopied,
        ]);
    }

    private function copyChildrenRecursively(\Neos\ContentRepository\Domain\Model\NodeInterface $source, \Neos\ContentRepository\Domain\Model\NodeInterface $target): int
    {
        $count = 0;
        foreach ($source->getChildNodes() as $sourceChild) {
            if ($sourceChild->getNodeType()->isOfType('Neos.Neos:Document')) {
                continue;
            }
            $childName = $sourceChild->getName() ?? uniqid('child-');
            $targetChild = $target->createNode(
                $childName,
                $sourceChild->getNodeType(),
                $sourceChild->getProperties()
            );
            $count++;
            $count += $this->copyChildrenRecursively($sourceChild, $targetChild);
        }
        return $count;
    }
}
