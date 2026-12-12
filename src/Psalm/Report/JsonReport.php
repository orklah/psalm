<?php

declare(strict_types=1);

namespace Psalm\Report;

use Override;
use Psalm\Internal\Analyzer\IssueData;
use Psalm\Internal\Json\Json;
use Psalm\Report;

use function implode;
use function iterator_to_array;

/**
 * @psalm-external-mutation-free
 * @api
 */
final class JsonReport extends Report
{
    /**
     * @psalm-mutation-free
     */
    #[Override]
    public function create(): string
    {
        return implode('', iterator_to_array($this->createParts(), false));
    }

    /**
     * One issue at a time: the report of a large project takes tens of MB as one string
     *
     * @return iterable<string>
     * @psalm-mutation-free
     */
    #[Override]
    public function createParts(): iterable
    {
        yield from Json::encodeListParts(
            self::getIssueArrays($this->issues_data),
            $this->pretty ? Json::PRETTY : Json::DEFAULT,
        );
        yield "\n";
    }

    /**
     * @param array<IssueData> $issues_data
     * @return iterable<array<string, mixed>>
     * @psalm-pure
     */
    private static function getIssueArrays(array $issues_data): iterable
    {
        foreach ($issues_data as $issue_data) {
            $issue_data = (array) $issue_data;
            unset(
                $issue_data['dupe_key'],
                $issue_data['group_key'],
                $issue_data['is_fixable'],
                $issue_data['headline'],
                $issue_data['headline_outline'],
            );
            yield $issue_data;
        }
    }
}
