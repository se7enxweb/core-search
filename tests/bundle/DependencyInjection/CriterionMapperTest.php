<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Bundle\CoreSearch\DependencyInjection;

use Doctrine\Common\Collections\Expr\Comparison;
use Doctrine\Common\Collections\Expr\CompositeExpression;
use Ibexa\Bundle\CoreSearch\DependencyInjection\IbexaCoreSearchExtension;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\CriterionInterface;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalOr;
use Ibexa\Contracts\CoreSearch\Values\Query\CriterionMapper;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The criterion mapper as the bundle registers it, with the mappers found by their service tag.
 */
final class CriterionMapperTest extends TestCase
{
    private CriterionMapper $mapper;

    protected function setUp(): void
    {
        $container = new ContainerBuilder();
        (new IbexaCoreSearchExtension())->load([], $container);
        $container->getDefinition(CriterionMapper::class)->setPublic(true);
        $container->compile();

        $mapper = $container->get(CriterionMapper::class);
        self::assertInstanceOf(CriterionMapper::class, $mapper);
        $this->mapper = $mapper;
    }

    public function testFieldValueCriterionKeepsFieldOperatorAndValue(): void
    {
        $operators = [
            FieldValueCriterion::COMPARISON_EQ => Comparison::EQ,
            FieldValueCriterion::COMPARISON_NEQ => Comparison::NEQ,
            FieldValueCriterion::COMPARISON_LT => Comparison::LT,
            FieldValueCriterion::COMPARISON_LTE => Comparison::LTE,
            FieldValueCriterion::COMPARISON_GT => Comparison::GT,
            FieldValueCriterion::COMPARISON_GTE => Comparison::GTE,
            FieldValueCriterion::COMPARISON_IN => Comparison::IN,
            FieldValueCriterion::COMPARISON_NIN => Comparison::NIN,
            FieldValueCriterion::COMPARISON_CONTAINS => Comparison::CONTAINS,
            FieldValueCriterion::COMPARISON_MEMBER_OF => Comparison::MEMBER_OF,
            FieldValueCriterion::COMPARISON_STARTS_WITH => Comparison::STARTS_WITH,
            FieldValueCriterion::COMPARISON_ENDS_WITH => Comparison::ENDS_WITH,
        ];

        foreach ($operators as $operator => $expected) {
            $this->assertComparison(
                'name',
                $expected,
                'value',
                $this->mapper->handle(new FieldValueCriterion('name', 'value', $operator))
            );
        }
    }

    public function testOperatorFollowsTheValueWhenNoneIsGiven(): void
    {
        $this->assertComparison('id', Comparison::EQ, 7, $this->mapper->handle(new FieldValueCriterion('id', 7)));
        $this->assertComparison('id', Comparison::IN, [7, 8], $this->mapper->handle(new FieldValueCriterion('id', [7, 8])));
    }

    public function testNestedLogicalCriteria(): void
    {
        $expression = $this->mapper->handle(new LogicalAnd(
            new FieldValueCriterion('status', 'open'),
            new LogicalOr(
                new FieldValueCriterion('name', 'a', FieldValueCriterion::COMPARISON_STARTS_WITH),
                new FieldValueCriterion('name', 'z', FieldValueCriterion::COMPARISON_ENDS_WITH)
            )
        ));

        self::assertInstanceOf(CompositeExpression::class, $expression);
        self::assertSame(CompositeExpression::TYPE_AND, $expression->getType());
        $and = $expression->getExpressionList();
        self::assertCount(2, $and);
        $this->assertComparison('status', Comparison::EQ, 'open', $and[0]);

        self::assertInstanceOf(CompositeExpression::class, $and[1]);
        self::assertSame(CompositeExpression::TYPE_OR, $and[1]->getType());
        $or = $and[1]->getExpressionList();
        self::assertCount(2, $or);
        $this->assertComparison('name', Comparison::STARTS_WITH, 'a', $or[0]);
        $this->assertComparison('name', Comparison::ENDS_WITH, 'z', $or[1]);
    }

    public function testUnknownOperatorIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('operator LIKE');

        $this->mapper->handle(new FieldValueCriterion('name', 'value', 'LIKE'));
    }

    public function testCriterionWithoutMapperIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to handle');

        $this->mapper->handle(new class() implements CriterionInterface {});
    }

    /**
     * @param mixed $value
     */
    private function assertComparison(
        string $field,
        string $operator,
        $value,
        object $expression
    ): void {
        self::assertInstanceOf(Comparison::class, $expression);
        self::assertSame($field, $expression->getField());
        self::assertSame($operator, $expression->getOperator());
        self::assertSame($value, $expression->getValue()->getValue());
    }
}
