<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\DocumentFeatureSet;

use Neos\Flow\Annotations as Flow;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class ResolveNodePathTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    #[Flow\Inject]
    protected LoggerInterface $logger;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'resolve_node_path',
            description: 'Resolves a human-readable URL path (e.g. /en/about/team or /about.html) to a document node. Returns the node address and metadata, or null if no match is found.',
            inputSchema: new ObjectSchema(properties: [
                'path' => (new StringSchema(
                    description: "URL path to resolve, e.g. '/en/about/team' or '/about.html'. Leading slash and file extension are optional."
                ))->required(),
                'workspace' => new StringSchema(
                    description: "Workspace name. Defaults to 'live'."
                ),
            ]),
            annotations: new Annotations(
                title: 'Resolve Node Path',
                readOnlyHint: true
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $rawPath = $input['path'] ?? '';
        $workspaceName = $input['workspace'] ?? 'live';

        $segments = $this->normalizePathSegments($rawPath);

        $context = $this->createContext($workspaceName);
        $rootNode = $context->getRootNode();

        // Try different dimension/site configurations
        $siteNodes = $rootNode->getChildNodes('Neos.Neos:Document');
        $matches = [];

        foreach ($siteNodes as $siteNode) {
            $result = $this->resolvePathInSite($siteNode, $segments);
            if ($result !== null) {
                $matches[] = $result;
            }
        }

        if (empty($matches)) {
            return Content::structuredWithFallback([
                'found' => false,
                'message' => "No document found for path: {$rawPath}",
            ]);
        }

        return Content::structuredWithFallback($matches);
    }

    /**
     * Normalize a URL path into segments.
     *
     * @return array<string>
     */
    private function normalizePathSegments(string $path): array
    {
        $path = \ltrim($path, '/');

        if (\str_ends_with($path, '.html')) {
            $path = \substr($path, 0, -5);
        }

        $segments = \array_filter(
            \explode('/', $path),
            fn(string $s): bool => $s !== ''
        );

        return \array_values($segments);
    }

    /**
     * @param array<string> $segments
     * @return array<string, mixed>|null
     */
    private function resolvePathInSite(\Neos\ContentRepository\Domain\Model\NodeInterface $siteNode, array $segments): ?array
    {
        if (empty($segments)) {
            return $this->buildNodeResult($siteNode, 'exact');
        }

        $result = $this->matchSegments($siteNode, $segments, 0);
        if ($result !== null) {
            return $this->buildNodeResult($result['node'], $result['matchType']);
        }

        return null;
    }

    /**
     * @param array<string> $segments
     * @return array{node: \Neos\ContentRepository\Domain\Model\NodeInterface, matchType: string}|null
     */
    private function matchSegments(\Neos\ContentRepository\Domain\Model\NodeInterface $node, array $segments, int $offset): ?array
    {
        if ($offset >= \count($segments)) {
            return null;
        }

        $uriPathSegment = $node->getProperty('uriPathSegment');

        if (!\is_string($uriPathSegment) || $uriPathSegment !== $segments[$offset]) {
            return null;
        }

        $newOffset = $offset + 1;

        if ($newOffset >= \count($segments)) {
            return [
                'node' => $node,
                'matchType' => 'exact',
            ];
        }

        foreach ($node->getChildNodes('Neos.Neos:Document') as $childNode) {
            $childResult = $this->matchSegments($childNode, $segments, $newOffset);
            if ($childResult !== null) {
                return $childResult;
            }
        }

        return [
            'node' => $node,
            'matchType' => 'partial',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildNodeResult(\Neos\ContentRepository\Domain\Model\NodeInterface $node, string $matchType): array
    {
        return [
            'nodeAddress' => $this->buildNodeAddress($node),
            'nodeTypeName' => $node->getNodeType()->getName(),
            'name' => $node->getName() ?? '',
            'title' => $node->getProperty('title') ?? '',
            'uriPathSegment' => $node->getProperty('uriPathSegment') ?? '',
            'urlPath' => $this->buildUrlPath($node),
            'matchType' => $matchType,
            'workspaceName' => $node->getWorkspace()?->getName() ?? 'live',
        ];
    }

    private function buildUrlPath(\Neos\ContentRepository\Domain\Model\NodeInterface $node): string
    {
        $segments = [];
        $currentNode = $node;

        while ($currentNode !== null) {
            $segment = $currentNode->getProperty('uriPathSegment');
            if (\is_string($segment) && $segment !== '') {
                \array_unshift($segments, $segment);
            }
            $currentNode = $currentNode->getParent();
        }

        if (empty($segments)) {
            return '/';
        }

        return '/' . \implode('/', $segments);
    }
}
