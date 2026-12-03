<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Contractor;
use App\Entity\FixedExpense;
use App\Entity\Household;
use App\Tests\DatabaseTestTrait;
use App\Tests\JwtTrait;
use App\Tests\TestDataTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FixedExpenseApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ReadsJsonTrait;
    use TestDataTrait;
    use JwtTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->initEntityManager($this->client->getKernel());
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->closeEntityManager();
    }

    public function testOpenApiDescribesTheAnswersWithEveryFieldThereAndWhatIsSentAsItMayCome(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi');

        self::assertResponseIsSuccessful();
        $document = self::decodeObject((string) $this->client->getResponse()->getContent());

        // An answer always has these fields, none of them null: a generated client gets them without "| null".
        $answer = self::objectAt($document, 'components', 'schemas', 'FixedExpense');
        self::assertSame(
            ['id', 'householdId', 'contractorId', 'contractorName', 'day', 'amount', 'currencyCode'],
            $answer['required'],
        );
        self::assertSame('integer', self::stringAt($answer, 'properties', 'day', 'type'));
        self::assertSame('string', self::stringAt($answer, 'properties', 'amount', 'type'));
        $plan = self::objectAt($document, 'components', 'schemas', 'FixedExpensePlan');
        self::assertSame(['accountId', 'month', 'createdCount'], $plan['required']);

        // What a client sends may lack anything: the validation then says what, with a code.
        $sent = self::objectAt($document, 'components', 'schemas', 'FixedExpense.FixedExpenseInput');
        self::assertSame(['integer', 'null'], self::objectAt($sent, 'properties', 'day')['type']);
        // A new fixed expense takes the household from the address; only a change can send one (and so move it).
        self::assertArrayNotHasKey('householdId', self::objectAt($sent, 'properties'));
        $change = self::objectAt(
            $document,
            'components',
            'schemas',
            'FixedExpense.FixedExpenseChangeInput.jsonMergePatch',
        );
        self::assertSame(['integer', 'null'], self::objectAt($change, 'properties', 'householdId')['type']);

        $collection = '/api/households/{householdId}/fixed_expenses';
        $answers = [
            ['/api/fixed_expenses/{id}', 'get', '200'],
            [$collection, 'post', '201'],
            ['/api/fixed_expenses/{id}', 'patch', '200'],
        ];
        foreach ($answers as [$path, $method, $status]) {
            $content = self::objectAt($document, 'paths', $path, $method, 'responses', $status, 'content');
            self::assertSame(
                '#/components/schemas/FixedExpense',
                self::stringAt($content, 'application/json', 'schema', '$ref'),
            );
        }
        $list = self::objectAt($document, 'paths', $collection, 'get', 'responses', '200', 'content');
        self::assertSame(
            '#/components/schemas/FixedExpense',
            self::stringAt($list, 'application/json', 'schema', 'items', '$ref'),
        );
        $body = self::objectAt($document, 'paths', $collection, 'post', 'requestBody', 'content');
        self::assertSame(
            '#/components/schemas/FixedExpense.FixedExpenseInput',
            self::stringAt($body, 'application/json', 'schema', '$ref'),
        );
        $changeBody = self::objectAt(
            $document,
            'paths',
            '/api/fixed_expenses/{id}',
            'patch',
            'requestBody',
            'content',
        );
        self::assertSame(
            '#/components/schemas/FixedExpense.FixedExpenseChangeInput.jsonMergePatch',
            self::stringAt($changeBody, 'application/merge-patch+json', 'schema', '$ref'),
        );
        // No list of every household's fixed expenses, and planning only per household.
        $paths = self::objectAt($document, 'paths');
        self::assertArrayNotHasKey('/api/fixed_expenses', $paths);
        self::assertArrayNotHasKey('/api/fixed_expenses/plan', $paths);
        self::assertArrayHasKey('/api/households/{householdId}/fixed_expenses/plan', $paths);
    }

    public function testListHasOnlyTheFixedExpensesOfTheHouseholdInTheirOrder(): void
    {
        $later = $this->createFixedExpense(day: 20);
        $earlier = $this->createFixedExpense(day: 3);
        $theirs = $this->createFixedExpense(day: 3, household: $this->household(ownFunds: false));

        $this->client->request('GET', $this->collectionUri(), server: $this->authHeaders());

        self::assertResponseIsSuccessful();
        $ids = $this->listedIds();
        self::assertSame([$earlier->getId(), $later->getId()], array_values(array_intersect(
            $ids,
            [$earlier->getId(), $later->getId(), $theirs->getId()],
        )));

        $this->client->request(
            'GET',
            $this->collectionUri($this->household(ownFunds: false)),
            server: $this->authHeaders(),
        );

        self::assertResponseIsSuccessful();
        self::assertSame([$theirs->getId()], $this->listedIds());
    }

    public function testListOfAHouseholdThatDoesNotExistIsNotFound(): void
    {
        $this->client->request('GET', '/api/households/999999999/fixed_expenses', server: $this->authHeaders());

        self::assertResponseStatusCodeSame(404);
        $problem = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame('household.not_found', self::problemCode($problem));
    }

    public function testPostCreatesTheFixedExpenseInTheHouseholdOfTheAddressAndIgnoresAHouseholdInTheBody(): void
    {
        $household = $this->household(ownFunds: false);

        $this->client->request('POST', $this->collectionUri($household), server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'contractorName' => 'Household API test '.uniqid(),
            'day' => 7,
            'amount' => '-70.00',
            'householdId' => $this->household()->getId(),
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(201);
        $data = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame($household->getId(), self::intAt($data, 'householdId'));
        $id = self::intAt($data, 'id');
        self::assertResponseHeaderSame('Location', '/api/fixed_expenses/'.$id);
        $this->em()->clear();
        self::assertSame($household->getId(), $this->em()->find(FixedExpense::class, $id)?->getHousehold()->getId());
    }

    public function testPostToAHouseholdThatDoesNotExistIsNotFoundAndCreatesNothing(): void
    {
        $countBefore = $this->em()->getRepository(FixedExpense::class)->count([]);

        // Not found even with a body that would not pass the validation: the address is checked first.
        $this->client->request('POST', '/api/households/999999999/fixed_expenses', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode(['day' => 29], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(404);
        $problem = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame('household.not_found', self::problemCode($problem));
        self::assertSame($countBefore, $this->em()->getRepository(FixedExpense::class)->count([]));
    }

    public function testGetAnswersWithTheHousehold(): void
    {
        $fixedExpense = $this->createFixedExpense(household: $this->household(ownFunds: false));

        $this->client->request('GET', '/api/fixed_expenses/'.$fixedExpense->getId(), server: $this->authHeaders());

        self::assertResponseIsSuccessful();
        $data = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame($this->household(ownFunds: false)->getId(), self::intAt($data, 'householdId'));
    }

    public function testPatchWithAnotherHouseholdMovesTheFixedExpenseThereUnderTheSameAddress(): void
    {
        $fixedExpense = $this->createFixedExpense(day: 9);
        $target = $this->household(ownFunds: false);

        $this->patch($fixedExpense, ['householdId' => $target->getId()]);

        self::assertResponseIsSuccessful();
        $data = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame($fixedExpense->getId(), self::intAt($data, 'id'));
        self::assertSame($target->getId(), self::intAt($data, 'householdId'));
        self::assertSame(9, self::intAt($data, 'day'));

        $this->client->request('GET', $this->collectionUri(), server: $this->authHeaders());
        self::assertNotContains($fixedExpense->getId(), $this->listedIds());
        $this->client->request('GET', $this->collectionUri($target), server: $this->authHeaders());
        self::assertContains($fixedExpense->getId(), $this->listedIds());
        $this->client->request('GET', '/api/fixed_expenses/'.$fixedExpense->getId(), server: $this->authHeaders());
        self::assertResponseIsSuccessful();
    }

    #[DataProvider('householdsThatKeepTheFixedExpense')]
    public function testPatchWithoutAnotherHouseholdKeepsTheFixedExpenseWhereItIs(bool $sendSameHousehold): void
    {
        $fixedExpense = $this->createFixedExpense();
        $body = ['day' => 21] + ($sendSameHousehold ? ['householdId' => $this->household()->getId()] : []);

        $this->patch($fixedExpense, $body);

        self::assertResponseIsSuccessful();
        $this->em()->clear();
        $reloaded = $this->em()->find(FixedExpense::class, $fixedExpense->getId());
        self::assertSame($this->household()->getId(), $reloaded?->getHousehold()->getId());
        self::assertSame(21, $reloaded->getDay());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function householdsThatKeepTheFixedExpense(): iterable
    {
        yield 'no householdId' => [false];
        yield 'the same householdId' => [true];
    }

    #[DataProvider('householdsThatCannotTakeTheFixedExpense')]
    public function testPatchWithAHouseholdThatCannotTakeItIsRejectedWithoutChange(
        mixed $householdId,
        string $code,
    ): void {
        $fixedExpense = $this->createFixedExpense();
        $before = $this->em()->getConnection()->fetchAllAssociative('SELECT * FROM fixed_expense ORDER BY id');

        $this->patch($fixedExpense, ['householdId' => $householdId, 'day' => 22]);

        self::assertResponseStatusCodeSame(422);
        $violations = self::fieldErrors(self::decodeObject((string) $this->client->getResponse()->getContent()));
        self::assertSame(['householdId' => $code], array_column($violations, 'code', 'propertyPath'));
        self::assertSame(
            $before,
            $this->em()->getConnection()->fetchAllAssociative('SELECT * FROM fixed_expense ORDER BY id'),
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function householdsThatCannotTakeTheFixedExpense(): iterable
    {
        yield 'a household that does not exist' => [999999999, 'household.not_found'];
        yield 'null' => [null, 'fixed_expense.household_required'];
    }

    public function testPostRejectsDay29WithoutSavingExpense(): void
    {
        $contractor = $this->createContractor('Invalid day API test '.uniqid());
        $countBefore = $this->em()->getRepository(FixedExpense::class)->count([]);

        $this->client->request('POST', $this->collectionUri(), server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'contractorId' => $contractor->getId(),
            'day' => 29,
            'amount' => '-150.00',
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(422);
        $error = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame('day: Day must be between 1 and 28.', self::stringAt($error, 'detail'));
        self::assertSame($countBefore, $this->em()->getRepository(FixedExpense::class)->count([]));
    }

    public function testPatchRejectsDay29WithoutChangingExpense(): void
    {
        $fixedExpense = $this->createFixedExpense();
        $id = $fixedExpense->getId();

        $this->patch($fixedExpense, ['day' => 29, 'amount' => '-99.99', 'description' => 'Changed description']);

        self::assertResponseStatusCodeSame(422);
        $error = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertSame('day: Day must be between 1 and 28.', self::stringAt($error, 'detail'));
        $this->em()->clear();
        $unchanged = $this->em()->find(FixedExpense::class, $id);
        self::assertNotNull($unchanged);
        self::assertSame(10, $unchanged->getDay());
        self::assertSame(-15000, $unchanged->getAmount());
        self::assertNull($unchanged->getDescription());
    }

    #[DataProvider('writeOperations')]
    public function testInvalidExpenseDoesNotKeepNewContractorOrChangeStoredExpenses(bool $patch): void
    {
        $fixedExpense = $patch ? $this->createFixedExpense() : null;
        $connection = $this->em()->getConnection();
        $contractorsBefore = $connection->fetchAllAssociative('SELECT * FROM contractor ORDER BY id');
        $expensesBefore = $connection->fetchAllAssociative('SELECT * FROM fixed_expense ORDER BY id');
        $body = [
            'contractorName' => 'Rejected expense contractor '.uniqid(),
            'day' => 20,
            'amount' => '30.00',
            'description' => 'Rejected change',
        ];

        if (null !== $fixedExpense) {
            $this->patch($fixedExpense, $body);
        } else {
            $this->client->request('POST', $this->collectionUri(), server: [
                'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
                'CONTENT_TYPE' => 'application/json',
            ], content: json_encode($body, JSON_THROW_ON_ERROR));
        }

        self::assertResponseStatusCodeSame(422);
        self::assertSame($contractorsBefore, $connection->fetchAllAssociative('SELECT * FROM contractor ORDER BY id'));
        self::assertSame($expensesBefore, $connection->fetchAllAssociative('SELECT * FROM fixed_expense ORDER BY id'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function writeOperations(): iterable
    {
        yield 'POST' => [false];
        yield 'PATCH' => [true];
    }

    #[DataProvider('writeOperations')]
    public function testDescriptionLongerThan255CharactersIsRejectedWithoutSaving(bool $patch): void
    {
        $fixedExpense = $patch ? $this->createFixedExpense() : null;
        $before = $this->em()->getConnection()->fetchAllAssociative('SELECT * FROM fixed_expense ORDER BY id');

        $this->writeExpense($fixedExpense, ['description' => str_repeat('a', 256)]);

        self::assertResponseStatusCodeSame(422);
        $violations = self::fieldErrors(self::decodeObject((string) $this->client->getResponse()->getContent()));
        $messages = array_column($violations, 'message', 'propertyPath');
        self::assertSame('The description cannot be longer than 255 characters.', $messages['description'] ?? null);
        self::assertSame(
            $before,
            $this->em()->getConnection()->fetchAllAssociative('SELECT * FROM fixed_expense ORDER BY id'),
        );
    }

    #[DataProvider('storedDescriptions')]
    public function testDescriptionIsStoredTrimmedAndBlankAsNull(bool $patch, string $sent, ?string $stored): void
    {
        $fixedExpense = $patch ? $this->createFixedExpense() : null;

        $this->writeExpense($fixedExpense, ['description' => $sent]);

        self::assertResponseStatusCodeSame($patch ? 200 : 201);
        $id = self::intAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'id');
        $this->em()->clear();
        self::assertSame($stored, $this->em()->find(FixedExpense::class, $id)?->getDescription());
    }

    /**
     * @return iterable<string, array{bool, string, ?string}>
     */
    public static function storedDescriptions(): iterable
    {
        foreach (['POST' => false, 'PATCH' => true] as $method => $patch) {
            yield $method.' 255 characters with surrounding spaces' => [
                $patch, '  '.str_repeat('ą', 255).'  ', str_repeat('ą', 255),
            ];
            yield $method.' only spaces' => [$patch, '   ', null];
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function writeExpense(?FixedExpense $fixedExpense, array $body): void
    {
        if (null !== $fixedExpense) {
            $this->patch($fixedExpense, $body);

            return;
        }

        $contractor = $this->createContractor('Description API test '.uniqid());
        $this->client->request('POST', $this->collectionUri(), server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($body + [
            'contractorId' => $contractor->getId(),
            'day' => 10,
            'amount' => '-150.00',
        ], JSON_THROW_ON_ERROR));
    }

    public function testPatchWithANewContractorNameAssignsTheFixedExpenseToACreatedContractor(): void
    {
        $fixedExpense = $this->createFixedExpense();
        $newName = 'Brand new contractor '.uniqid();

        $this->patch($fixedExpense, ['contractorName' => $newName]);

        self::assertResponseIsSuccessful();
        $this->em()->clear();
        $reloaded = $this->em()->find(FixedExpense::class, $fixedExpense->getId());
        self::assertSame($newName, $reloaded?->getContractor()->getName());
        self::assertSame(-15000, $reloaded->getAmount());
    }

    public function testPatchWithTheNameOfAnExistingContractorAssignsThatContractor(): void
    {
        $fixedExpense = $this->createFixedExpense();
        $existing = $this->createContractor('Existing '.uniqid());
        $contractorsBefore = $this->em()->getRepository(Contractor::class)->count([]);

        $this->patch($fixedExpense, ['contractorName' => $existing->getName()]);

        self::assertResponseIsSuccessful();
        $this->em()->clear();
        $reloaded = $this->em()->find(FixedExpense::class, $fixedExpense->getId());
        self::assertSame($existing->getId(), $reloaded?->getContractor()->getId());
        self::assertSame($contractorsBefore, $this->em()->getRepository(Contractor::class)->count([]));
    }

    public function testPatchWithANewContractorIdAssignsThatContractor(): void
    {
        $fixedExpense = $this->createFixedExpense();
        $other = $this->createContractor('Other '.uniqid());

        $this->patch($fixedExpense, ['contractorId' => $other->getId()]);

        self::assertResponseIsSuccessful();
        $this->em()->clear();
        $reloaded = $this->em()->find(FixedExpense::class, $fixedExpense->getId());
        self::assertSame($other->getId(), $reloaded?->getContractor()->getId());
    }

    public function testPatchWithoutAContractorKeepsTheCurrentOne(): void
    {
        $fixedExpense = $this->createFixedExpense();
        $contractorId = $fixedExpense->getContractor()->getId();

        $this->patch($fixedExpense, ['day' => 20]);

        self::assertResponseIsSuccessful();
        $this->em()->clear();
        $reloaded = $this->em()->find(FixedExpense::class, $fixedExpense->getId());
        self::assertSame($contractorId, $reloaded?->getContractor()->getId());
        self::assertSame(20, $reloaded->getDay());
    }

    #[DataProvider('outOfRangeAmounts')]
    public function testPatchRejectsOutOfRangeAmountWithoutChangingExpenseOrCreatingContractor(string $amount): void
    {
        $expense = $this->createFixedExpense();
        $id = $expense->getId();
        $contractorId = $expense->getContractor()->getId();
        $contractorsBefore = $this->em()->getRepository(Contractor::class)->count([]);

        $this->patch($expense, [
            'amount' => $amount,
            'day' => 20,
            'description' => 'Must not be saved',
            'contractorName' => 'Rejected amount '.uniqid(),
        ]);

        self::assertResponseStatusCodeSame(422);
        $error = self::decodeObject((string) $this->client->getResponse()->getContent());
        $violations = self::fieldErrors($error);
        self::assertCount(1, $violations);
        self::assertSame('amount', self::stringAt($violations[0], 'propertyPath'));
        $this->em()->clear();
        $unchanged = $this->em()->find(FixedExpense::class, $id);
        self::assertNotNull($unchanged);
        self::assertSame(-15000, $unchanged->getAmount());
        self::assertSame(10, $unchanged->getDay());
        self::assertNull($unchanged->getDescription());
        self::assertSame($contractorId, $unchanged->getContractor()->getId());
        self::assertSame($contractorsBefore, $this->em()->getRepository(Contractor::class)->count([]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function outOfRangeAmounts(): iterable
    {
        yield 'below minimum' => ['-1000000.00'];
        yield 'zero' => ['0.00'];
        yield 'negative 17 digits' => ['-'.str_repeat('9', 17)];
        yield 'negative 33 digits' => ['-'.str_repeat('9', 33)];
        yield 'positive 33 digits' => [str_repeat('9', 33)];
    }

    private function collectionUri(?Household $household = null): string
    {
        return '/api/households/'.($household ?? $this->household())->getId().'/fixed_expenses';
    }

    /**
     * @return list<int> the ids of the fixed expenses in the listed answer, in its order
     */
    private function listedIds(): array
    {
        $list = self::decodeList((string) $this->client->getResponse()->getContent());

        return array_map(static fn (array $item): int => self::intAt($item, 'id'), $list);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function patch(FixedExpense $fixedExpense, array $body): void
    {
        $this->client->request(
            'PATCH',
            '/api/fixed_expenses/'.$fixedExpense->getId(),
            server: [
                'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
                'CONTENT_TYPE' => 'application/merge-patch+json',
            ],
            content: json_encode($body, JSON_THROW_ON_ERROR),
        );
    }
}
