<?php

declare(strict_types=1);

namespace App\Tests\Api;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Account;
use App\Entity\AccountOperation;
use App\Entity\Contractor;
use App\Entity\FixedExpense;
use App\Entity\GoldAsset;
use App\Tests\DatabaseTestTrait;
use App\Tests\JwtTrait;
use App\Tests\TestDataTrait;
use App\Validator\NoNullCharacter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Every API validation violation carries a stable "code" (our translation key, or "validation.<symfony error>")
 * and whitelisted "params", so a client can build its own message without parsing the English "message".
 */
final class ValidationViolationCodeApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ReadsJsonTrait;
    use TestDataTrait;
    use JwtTrait;

    /** The fixed expenses of the own-funds household; the requests fill in {householdId} (withOwnHousehold()). */
    private const string FIXED_EXPENSES = '/api/households/{householdId}/fixed_expenses';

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

    public function testOwnConstraintMessagesBecomeTheCodes(): void
    {
        $this->postTransfer(['amountFrom' => '0']);

        self::assertSame([
            'fromAccountId' => ['code' => 'transfer.from_account_required', 'params' => []],
            'toAccountId' => ['code' => 'transfer.to_account_required', 'params' => []],
            'operationDate' => ['code' => 'common.date_not_blank', 'params' => []],
            'amountFrom' => [
                'code' => 'transfer.amount_out_of_range',
                'params' => ['min' => '0.01', 'max' => '999999.99'],
            ],
        ], $this->codesAndParams());
    }

    /**
     * The error format is negotiated separately from the resource format: a client preferring Problem JSON for
     * errors gets the same violation codes as a plain JSON client.
     */
    public function testViolationCodesAreTheSameInEveryErrorFormat(): void
    {
        $this->postTransfer([], 'application/json;q=0.5, application/problem+json');

        self::assertStringStartsWith(
            'application/problem+json',
            (string) $this->client->getResponse()->headers->get('Content-Type'),
        );
        $problem = self::decodeObject((string) $this->client->getResponse()->getContent());
        self::assertArrayNotHasKey('@context', $problem);
        self::assertSame(
            ['code' => 'transfer.from_account_required', 'params' => []],
            $this->codesAndParams()['fromAccountId'] ?? null,
        );
    }

    public function testEmptyParamsAreAnObjectNotAList(): void
    {
        $this->postTransfer([]);

        self::assertStringContainsString(
            '"code":"transfer.from_account_required","params":{}',
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testLengthLimitIsExposedButTheSubmittedValueIsNot(): void
    {
        $tooLong = str_repeat('x', 256);

        $this->postTransfer(['description' => $tooLong]);

        self::assertSame(
            ['code' => 'common.description_max_length', 'params' => ['limit' => '255', 'max' => '255']],
            $this->codesAndParams()['description'] ?? null,
        );
        self::assertStringNotContainsString($tooLong, (string) $this->client->getResponse()->getContent());
    }

    /**
     * The contractor is created from this name, so without the limit a too long one fails in the database (500).
     *
     * @param array<string, mixed> $valid
     */
    #[DataProvider('resourcesWithAContractorName')]
    public function testTooLongContractorNameIsAViolationOnCreateAndUpdate(string $uri, array $valid): void
    {
        if ('/api/account_operations' === $uri) {
            $account = $this->account('Bank1-ROR-PLN');
            $valid['accountId'] = $account->getId();
        }

        $tooLong = str_repeat('x', 256);
        $expected = ['code' => 'contractor.name_max_length', 'params' => ['limit' => '255', 'max' => '255']];
        $headers = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
        ];
        /** @param array<string, mixed> $payload */
        $send = function (string $method, string $target, string $type, array $payload) use ($headers): void {
            $this->client->request(
                $method,
                $this->withOwnHousehold($target),
                server: $headers + ['CONTENT_TYPE' => $type],
                content: json_encode($payload, JSON_THROW_ON_ERROR),
            );
        };

        $send('POST', $uri, 'application/json', ['contractorName' => $tooLong] + $valid);
        self::assertSame($expected, $this->codesAndParams()['contractorName'] ?? null);

        $send('POST', $uri, 'application/json', ['contractorName' => 'Length test'] + $valid);
        self::assertResponseStatusCodeSame(201);
        $created = (string) $this->client->getResponse()->headers->get('Location');

        $send('PATCH', $created, 'application/merge-patch+json', ['contractorName' => $tooLong]);
        self::assertSame($expected, $this->codesAndParams()['contractorName'] ?? null);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function resourcesWithAContractorName(): iterable
    {
        yield 'operation' => ['/api/account_operations', ['operationDate' => '2026-05-05', 'amount' => '-1.00']];
        yield 'fixed expense' => [self::FIXED_EXPENSES, ['day' => 5, 'amount' => '-1.00']];
    }

    #[DataProvider('daysOutOfRange')]
    public function testDayOutOfRangeIsAViolationOnCreateAndUpdate(int $day): void
    {
        $expected = ['code' => 'fixed_expense.day_out_of_range', 'params' => ['min' => '1', 'max' => '28']];
        $valid = ['contractorName' => 'Day test', 'amount' => '-1.00'];

        $this->send('POST', self::FIXED_EXPENSES, ['day' => $day] + $valid);
        self::assertSame(['day' => $expected], $this->codesAndParams());

        $this->send('POST', self::FIXED_EXPENSES, ['day' => 5] + $valid);
        self::assertResponseStatusCodeSame(201);
        $id = self::intAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'id');

        $this->send('PATCH', '/api/fixed_expenses/'.$id, ['day' => $day]);
        self::assertSame(['day' => $expected], $this->codesAndParams());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function daysOutOfRange(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'above the maximum' => [29];
    }

    /**
     * Also amounts that are rounded to zero when stored.
     */
    #[DataProvider('zeroAmounts')]
    public function testZeroAmountIsAViolationOnCreateAndUpdate(string $amount): void
    {
        $expected = ['amount' => ['code' => 'common.amount_cannot_be_zero', 'params' => []]];
        $valid = $this->validOperation();
        $countBefore = $this->rowCounts();

        $this->send('POST', '/api/account_operations', ['amount' => $amount] + $valid);
        self::assertSame($expected, $this->codesAndParams());
        self::assertSame($countBefore, $this->rowCounts());

        $this->send('POST', '/api/account_operations', ['amount' => '-1.00'] + $valid);
        self::assertResponseStatusCodeSame(201);
        $id = self::intAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'id');

        $this->send('PATCH', '/api/account_operations/'.$id, ['amount' => $amount]);
        self::assertSame($expected, $this->codesAndParams());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function zeroAmounts(): iterable
    {
        yield 'zero' => ['0'];
        yield 'with decimals' => ['0.00'];
        yield 'negative zero' => ['-0'];
        yield 'rounded down to zero' => ['0.004'];
        yield 'negative, rounded to zero' => ['-0.004'];
    }

    public function testSmallestAmountIsNotTreatedAsZero(): void
    {
        $this->send('POST', '/api/account_operations', ['amount' => '0.005'] + $this->validOperation());

        self::assertResponseStatusCodeSame(201);
        self::assertSame(
            '0.01',
            self::stringAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'amount'),
        );
    }

    /**
     * @param array<string, mixed> $contractor
     */
    #[DataProvider('missingContractors')]
    public function testMissingContractorIsAViolationAndNothingIsStored(array $contractor): void
    {
        $expected = ['contractorName' => ['code' => 'contractor.id_or_name_required', 'params' => []]];
        $countBefore = $this->rowCounts();

        $operation = $this->validOperation();
        unset($operation['contractorName']);

        $this->send('POST', '/api/account_operations', $contractor + $operation);
        self::assertSame($expected, $this->codesAndParams());

        $this->send('POST', self::FIXED_EXPENSES, $contractor + ['day' => 5, 'amount' => '-1.00']);
        self::assertSame($expected, $this->codesAndParams());

        self::assertSame($countBefore, $this->rowCounts());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function missingContractors(): iterable
    {
        yield 'no fields' => [[]];
        yield 'both null' => [['contractorId' => null, 'contractorName' => null]];
        yield 'empty name' => [['contractorName' => '']];
        yield 'name of spaces' => [['contractorName' => '   ']];
    }

    public function testMissingContractorIsReportedTogetherWithOtherFields(): void
    {
        $this->send('POST', self::FIXED_EXPENSES, ['day' => 29, 'amount' => '1.00']);

        self::assertSame(
            ['contractorName', 'day', 'amount'],
            array_keys($this->codesAndParams()),
        );
    }

    /**
     * @param array<string, mixed> $contractor
     */
    #[DataProvider('clearedContractors')]
    public function testClearingTheContractorIsAViolationOnUpdate(array $contractor): void
    {
        $valid = ['contractorName' => 'Clear test', 'day' => 5, 'amount' => '-1.00'];
        $this->send('POST', self::FIXED_EXPENSES, $valid);
        self::assertResponseStatusCodeSame(201);
        $id = self::intAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'id');

        $this->send('PATCH', '/api/fixed_expenses/'.$id, $contractor);

        self::assertSame(
            ['contractorName' => ['code' => 'contractor.id_or_name_required', 'params' => []]],
            $this->codesAndParams(),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function clearedContractors(): iterable
    {
        yield 'both null' => [['contractorId' => null, 'contractorName' => null]];
        yield 'blank name' => [['contractorName' => '   ']];
    }

    public function testUpdateWithoutContractorFieldsKeepsTheContractor(): void
    {
        $this->send('POST', self::FIXED_EXPENSES, ['contractorName' => 'Keep test', 'day' => 5, 'amount' => '-1.00']);
        self::assertResponseStatusCodeSame(201);
        $id = self::intAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'id');

        $this->send('PATCH', '/api/fixed_expenses/'.$id, ['day' => 6]);

        self::assertResponseIsSuccessful();
        self::assertSame(
            'Keep test',
            self::stringAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'contractorName'),
        );
    }

    public function testHiddenNullIsAViolationAndTheAccountStaysUnchanged(): void
    {
        $account = $this->account('Bank1-ROR-PLN');
        $hidden = $account->isHidden();

        $this->send('PATCH', '/api/accounts/'.$account->getId(), ['hidden' => null]);

        self::assertSame(
            ['hidden' => ['code' => 'account.hidden_not_null', 'params' => []]],
            $this->codesAndParams(),
        );
        $this->em()->clear();
        self::assertSame($hidden, $this->em()->find(Account::class, $account->getId())?->isHidden());
    }

    #[DataProvider('idsOfMissingRecords')]
    public function testIdOfAMissingRecordIsAViolationOnItsField(
        string $uri,
        string $field,
        int|string $id,
        string $code,
    ): void {
        $countBefore = $this->rowCounts();

        $this->send('POST', $uri, [$field => $id]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['code' => $code, 'params' => []], $this->codesAndParams()[$field] ?? null);
        self::assertSame($countBefore, $this->rowCounts());
    }

    /**
     * @return iterable<string, array{string, string, int|string, string}>
     */
    public static function idsOfMissingRecords(): iterable
    {
        $fields = [
            ['/api/account_operations', 'accountId', 'account.not_found'],
            ['/api/account_operations', 'contractorId', 'contractor.not_found'],
            [self::FIXED_EXPENSES, 'contractorId', 'contractor.not_found'],
            ['/api/transfers', 'fromAccountId', 'account.not_found'],
            ['/api/transfers', 'toAccountId', 'account.not_found'],
            ['/api/currency_exchange_rates', 'bankId', 'bank.not_found'],
            ['/api/gold_prices', 'goldAssetId', 'gold_asset.not_found'],
            ['/api/gold_assets', 'formId', 'gold_form.not_found'],
        ];
        foreach ($fields as [$uri, $field, $code]) {
            yield "{$uri} {$field}" => [$uri, $field, 999999999, $code];
            yield "{$uri} {$field} above the database limit" => [$uri, $field, 2147483648, $code];
        }
        yield 'currency code' => ['/api/currency_exchange_rates', 'currencyCode', 'XXX', 'currency.not_found'];
        yield 'lowercase currency' => ['/api/currency_exchange_rates', 'currencyCode', 'chf', 'currency.not_found'];
    }

    public function testMissingContractorIdIsAViolationOnUpdate(): void
    {
        $this->send('POST', self::FIXED_EXPENSES, ['contractorName' => 'Update', 'day' => 5, 'amount' => '-1.00']);
        self::assertResponseStatusCodeSame(201);
        $id = self::intAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'id');

        $this->send('PATCH', '/api/fixed_expenses/'.$id, ['contractorId' => 999999999]);

        self::assertSame(
            ['contractorId' => ['code' => 'contractor.not_found', 'params' => []]],
            $this->codesAndParams(),
        );
    }

    public function testMissingRecordIsReportedTogetherWithOtherFields(): void
    {
        $this->send('POST', '/api/transfers', [
            'fromAccountId' => 999999999,
            'toAccountId' => 999999998,
            'operationDate' => '2026-05-05',
            'amountFrom' => '0',
        ]);

        self::assertSame(
            ['fromAccountId', 'toAccountId', 'amountFrom'],
            array_keys($this->codesAndParams()),
        );
    }

    public function testRecordFromTheAddressStaysNotFound(): void
    {
        $this->send('PATCH', '/api/fixed_expenses/999999999', ['day' => 5]);

        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('isMainValuesOtherThanTrue')]
    public function testIsMainOtherThanTrueIsAViolationOnAnyAccount(mixed $isMain): void
    {
        $main = $this->accountId('Bank1-ROR-PLN');
        $other = $this->accountId('Bank1-WAK-PLN');
        $this->send('PATCH', '/api/accounts/'.$main, ['isMain' => true]);
        self::assertResponseIsSuccessful();
        $expected = ['isMain' => ['code' => 'account.is_main_must_be_true', 'params' => []]];

        foreach ([$main, $other] as $id) {
            $this->send('PATCH', '/api/accounts/'.$id, ['isMain' => $isMain]);
            self::assertSame($expected, $this->codesAndParams());
        }

        $this->em()->clear();
        self::assertTrue($this->em()->find(Account::class, $main)?->isMain());
        self::assertFalse($this->em()->find(Account::class, $other)?->isMain());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function isMainValuesOtherThanTrue(): iterable
    {
        yield 'false' => [false];
        yield 'null' => [null];
        yield 'text' => ['x'];
        yield 'text true' => ['true'];
        yield 'one' => [1];
        yield 'zero' => [0];
        yield 'list' => [[true]];
        yield 'object' => [new \stdClass()];
    }

    public function testIsMainTrueMovesTheMainAccount(): void
    {
        $previous = $this->accountId('Bank1-ROR-PLN');
        $next = $this->accountId('Bank1-WAK-PLN');
        $this->send('PATCH', '/api/accounts/'.$previous, ['isMain' => true]);
        self::assertResponseIsSuccessful();

        $this->send('PATCH', '/api/accounts/'.$next, ['isMain' => true]);

        self::assertResponseIsSuccessful();
        $this->em()->clear();
        self::assertFalse($this->em()->find(Account::class, $previous)?->isMain());
        self::assertTrue($this->em()->find(Account::class, $next)?->isMain());
    }

    public function testIsMainTrueInAnotherHouseholdKeepsTheMainAccountOfTheFirst(): void
    {
        $ours = $this->accountId('Bank1-ROR-PLN');
        $theirs = $this->accountId('Bank2-MATKA-ROR');
        $this->send('PATCH', '/api/accounts/'.$ours, ['isMain' => true]);
        self::assertResponseIsSuccessful();

        $this->send('PATCH', '/api/accounts/'.$theirs, ['isMain' => true]);

        self::assertResponseIsSuccessful();
        $this->em()->clear();
        self::assertTrue($this->em()->find(Account::class, $ours)?->isMain());
        self::assertTrue($this->em()->find(Account::class, $theirs)?->isMain());
    }

    public function testLeavingIsMainOutKeepsItOnEveryAccount(): void
    {
        $main = $this->accountId('Bank1-ROR-PLN');
        $other = $this->accountId('Bank1-WAK-PLN');
        $this->send('PATCH', '/api/accounts/'.$main, ['isMain' => true]);
        self::assertResponseIsSuccessful();

        foreach ([$main, $other] as $id) {
            $this->send('PATCH', '/api/accounts/'.$id, ['hidden' => false]);
            self::assertResponseIsSuccessful();
        }

        $this->em()->clear();
        self::assertTrue($this->em()->find(Account::class, $main)?->isMain());
        self::assertFalse($this->em()->find(Account::class, $other)?->isMain());
    }

    /**
     * @param array<string, mixed>  $contractor
     * @param array<string, string> $expected
     */
    #[DataProvider('refusedContractorsOnCreate')]
    public function testContractorFieldsRefusedOnCreate(array $contractor, array $expected): void
    {
        $existing = $this->createContractor('Contractor rules test');
        $contractor = $this->withExistingId($contractor, $existing);
        $countBefore = $this->rowCounts();

        foreach ($this->validContractorlessPayloads() as $uri => $valid) {
            $this->send('POST', $uri, $contractor + $valid);

            self::assertResponseStatusCodeSame(422);
            self::assertSame($expected, $this->violationCodes());
        }

        self::assertSame($countBefore, $this->rowCounts());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function refusedContractorsOnCreate(): iterable
    {
        $null = 'contractor.null_not_allowed';
        $required = 'contractor.id_or_name_required';

        yield 'null id with a name' => [['contractorId' => null, 'contractorName' => 'X'], ['contractorId' => $null]];
        yield 'null id alone' => [['contractorId' => null], ['contractorId' => $null]];
        yield 'null name alone' => [['contractorName' => null], ['contractorName' => $null]];
        yield 'id with a null name' => [
            ['contractorId' => 'existing', 'contractorName' => null],
            ['contractorName' => $null],
        ];
        yield 'both null' => [['contractorId' => null, 'contractorName' => null], ['contractorName' => $required]];
        yield 'nothing' => [[], ['contractorName' => $required]];
        yield 'blank name' => [['contractorName' => '  '], ['contractorName' => $required]];
        yield 'id with a blank name' => [
            ['contractorId' => 'existing', 'contractorName' => '  '],
            ['contractorName' => 'contractor.name_not_blank'],
        ];
        yield 'id with another name' => [
            ['contractorId' => 'existing', 'contractorName' => 'Someone else'],
            ['contractorName' => 'contractor.id_name_mismatch'],
        ];
        yield 'id with the name in another letter case' => [
            ['contractorId' => 'existing', 'contractorName' => 'contractor rules test'],
            ['contractorName' => 'contractor.id_name_mismatch'],
        ];
        yield 'unknown id' => [['contractorId' => 999999999], ['contractorId' => 'contractor.not_found']];
    }

    /**
     * @param array<string, mixed> $contractor
     */
    #[DataProvider('acceptedContractorsOnCreate')]
    public function testContractorFieldsAcceptedOnCreate(array $contractor, string $expectedName): void
    {
        $existing = $this->createContractor('Contractor rules test');
        $contractor = $this->withExistingId($contractor, $existing);

        foreach ($this->validContractorlessPayloads() as $uri => $valid) {
            $this->send('POST', $uri, $contractor + $valid);

            self::assertResponseStatusCodeSame(201);
            self::assertSame(
                $expectedName,
                self::stringAt(
                    self::decodeObject((string) $this->client->getResponse()->getContent()),
                    'contractorName',
                ),
            );
        }

        self::assertCount(1, $this->em()->getRepository(Contractor::class)->findBy(['name' => $expectedName]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function acceptedContractorsOnCreate(): iterable
    {
        $name = 'Contractor rules test';

        yield 'id alone' => [['contractorId' => 'existing'], $name];
        yield 'id with its name' => [['contractorId' => 'existing', 'contractorName' => $name], $name];
        yield 'id with its name and spaces' => [
            ['contractorId' => 'existing', 'contractorName' => "  {$name}  "],
            $name,
        ];
        yield 'existing name' => [['contractorName' => $name], $name];
        yield 'existing name with spaces' => [['contractorName' => "  {$name} "], $name];
        yield 'new name' => [['contractorName' => 'Brand new contractor'], 'Brand new contractor'];
        yield 'name in another letter case is a new contractor' => [
            ['contractorName' => 'contractor RULES test'],
            'contractor RULES test',
        ];
    }

    /**
     * @param array<string, mixed>  $contractor
     * @param array<string, string> $expected
     */
    #[DataProvider('refusedContractorsOnUpdate')]
    public function testContractorFieldsRefusedOnUpdate(array $contractor, array $expected): void
    {
        $existing = $this->createContractor('Contractor rules test');
        $contractor = $this->withExistingId($contractor, $existing);

        foreach ($this->recordsWithContractor($existing) as $uri) {
            $this->send('PATCH', $uri, $contractor);

            self::assertResponseStatusCodeSame(422);
            self::assertSame($expected, $this->violationCodes());

            $this->send('GET', $uri, []);
            self::assertSame(
                $existing->getName(),
                self::stringAt(
                    self::decodeObject((string) $this->client->getResponse()->getContent()),
                    'contractorName',
                ),
            );
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function refusedContractorsOnUpdate(): iterable
    {
        $null = 'contractor.null_not_allowed';
        $required = 'contractor.id_or_name_required';

        yield 'null id alone' => [['contractorId' => null], ['contractorName' => $required]];
        yield 'null id with a blank name' => [
            ['contractorId' => null, 'contractorName' => '  '],
            ['contractorName' => $required],
        ];
        yield 'both null' => [['contractorId' => null, 'contractorName' => null], ['contractorName' => $required]];
        yield 'null name alone' => [['contractorName' => null], ['contractorName' => $null]];
        yield 'id with a null name' => [
            ['contractorId' => 'existing', 'contractorName' => null],
            ['contractorName' => $null],
        ];
        yield 'blank name alone' => [['contractorName' => '  '], ['contractorName' => $required]];
        yield 'id with a blank name' => [
            ['contractorId' => 'existing', 'contractorName' => '  '],
            ['contractorName' => 'contractor.name_not_blank'],
        ];
        yield 'id with another name' => [
            ['contractorId' => 'existing', 'contractorName' => 'Someone else'],
            ['contractorName' => 'contractor.id_name_mismatch'],
        ];
        yield 'unknown id' => [['contractorId' => 999999999], ['contractorId' => 'contractor.not_found']];
    }

    /**
     * @param array<string, mixed> $contractor
     */
    #[DataProvider('acceptedContractorsOnUpdate')]
    public function testContractorFieldsAcceptedOnUpdate(array $contractor, string $expectedName): void
    {
        $existing = $this->createContractor('Contractor rules test');
        $other = $this->createContractor('Other rules contractor');
        $contractor = $this->withExistingId($contractor, $other);

        foreach ($this->recordsWithContractor($existing) as $uri) {
            $this->send('PATCH', $uri, $contractor);

            self::assertResponseIsSuccessful();
            self::assertSame(
                $expectedName,
                self::stringAt(
                    self::decodeObject((string) $this->client->getResponse()->getContent()),
                    'contractorName',
                ),
            );

            $this->send('PATCH', $uri, $contractor);
            self::assertResponseIsSuccessful();
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function acceptedContractorsOnUpdate(): iterable
    {
        $current = 'Contractor rules test';
        $other = 'Other rules contractor';

        yield 'no contractor fields' => [[], $current];
        yield 'null id with a new name' => [['contractorId' => null, 'contractorName' => 'Brand new'], 'Brand new'];
        yield 'null id with an existing name' => [['contractorId' => null, 'contractorName' => $other], $other];
        yield 'null id with the current name' => [['contractorId' => null, 'contractorName' => $current], $current];
        yield 'another id' => [['contractorId' => 'existing'], $other];
        yield 'another id with its name' => [['contractorId' => 'existing', 'contractorName' => $other], $other];
        yield 'new name alone' => [['contractorName' => 'Brand new'], 'Brand new'];
        yield 'existing name alone' => [['contractorName' => $other], $other];
    }

    public function testRecordSentBackAfterReadingItKeepsItsContractor(): void
    {
        $existing = $this->createContractor('Contractor rules test');

        foreach ($this->recordsWithContractor($existing) as $uri) {
            $this->send('PATCH', $uri, [
                'contractorId' => $existing->getId(),
                'contractorName' => $existing->getName(),
            ]);

            self::assertResponseIsSuccessful();
        }
    }

    /**
     * The database driver cuts text at a NUL character: "ab\0cd" would be stored as "ab".
     *
     * @param array<string, mixed> $payload
     */
    #[DataProvider('textFieldsWithANullCharacter')]
    public function testNullCharacterInTextIsAViolationAndNothingIsStored(
        string $uri,
        array $payload,
        string $field,
    ): void {
        $countBefore = $this->rowCounts();

        $this->client->request('POST', $this->withOwnHousehold($uri), server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, JSON_THROW_ON_ERROR));

        self::assertSame(
            ['code' => 'common.text_contains_null_character', 'params' => []],
            $this->codesAndParams()[$field] ?? null,
        );
        self::assertSame($countBefore, $this->rowCounts());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function textFieldsWithANullCharacter(): iterable
    {
        $text = "ab\0cd";
        yield 'contractor name' => ['/api/contractors', ['name' => $text], 'name'];
        yield 'operation contractor name' => ['/api/account_operations', ['contractorName' => $text], 'contractorName'];
        yield 'operation description' => ['/api/account_operations', ['description' => $text], 'description'];
        yield 'fixed expense contractor name' => [self::FIXED_EXPENSES, ['contractorName' => $text], 'contractorName'];
        yield 'fixed expense description' => [self::FIXED_EXPENSES, ['description' => $text], 'description'];
        yield 'transfer description' => ['/api/transfers', ['description' => $text], 'description'];
        yield 'gold asset description' => ['/api/gold_assets', ['description' => $text], 'description'];
    }

    /**
     * @param array{code: string, params: array<string, string>} $expected
     */
    #[DataProvider('invalidSearchTexts')]
    public function testSearchFiltersRejectInvalidText(string $query, array $expected): void
    {
        $headers = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
        ];

        foreach (['/api/contractors?name=' => 'name', '/api/account_operations?q=' => 'q'] as $uri => $parameter) {
            $this->client->request('GET', $uri.$query, server: $headers);

            self::assertSame($expected, $this->codesAndParams()[$parameter] ?? null, $uri);
        }
    }

    /**
     * @return iterable<string, array{string, array{code: string, params: array<string, string>}}>
     */
    public static function invalidSearchTexts(): iterable
    {
        yield 'null character' => ['ab%00cd', ['code' => 'common.text_contains_null_character', 'params' => []]];
    }

    public function testTooLongSearchTextIsAViolationWithTheLimitsOfEachFilter(): void
    {
        $headers = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
        ];
        $tooLong = str_repeat('a', 256);

        $this->client->request('GET', '/api/contractors?name='.$tooLong, server: $headers);
        self::assertSame(
            ['code' => 'validation.too_long', 'params' => ['min' => '1', 'limit' => '255', 'max' => '255']],
            $this->codesAndParams()['name'] ?? null,
        );

        $this->client->request('GET', '/api/account_operations?q='.$tooLong, server: $headers);
        self::assertSame(
            ['code' => 'validation.too_long', 'params' => ['min' => '1', 'limit' => '255', 'max' => '255']],
            $this->codesAndParams()['q'] ?? null,
        );
    }

    public function testOneCharacterContractorCanBeCreatedAndFoundFirst(): void
    {
        $headers = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
        ];

        $this->client->request('POST', '/api/contractors', server: $headers + [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode(['name' => 'X'], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);

        $this->client->request('GET', '/api/contractors?name=%20x%20', server: $headers);
        self::assertResponseIsSuccessful();
        $members = self::decodeList((string) $this->client->getResponse()->getContent());
        self::assertSame('X', $members[0]['name'] ?? null);
    }

    public function testBlankContractorNameIsAViolation(): void
    {
        $this->client->request('POST', '/api/contractors', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode(['name' => ' '], JSON_THROW_ON_ERROR));

        self::assertSame(
            ['name' => ['code' => 'contractor.name_not_blank', 'params' => []]],
            $this->codesAndParams(),
        );
    }

    public function testBlankSearchFiltersGetOneViolation(): void
    {
        $headers = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
        ];

        $this->client->request('GET', '/api/account_operations?q=%20%20', server: $headers);
        self::assertSame(['q' => ['code' => 'validation.is_blank', 'params' => []]], $this->codesAndParams());

        $this->client->request('GET', '/api/contractors?name=%20%20', server: $headers);
        self::assertSame(['name' => ['code' => 'validation.is_blank', 'params' => []]], $this->codesAndParams());
    }

    /**
     * A query parameter of the wrong type is a violation like a field of the wrong type, with the JSON type.
     */
    public function testShowHiddenThatIsNotABooleanIsAWrongTypeViolation(): void
    {
        $this->client->request('GET', '/api/summary?showHidden=maybe', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
        ]);

        self::assertSame(
            ['showHidden' => ['code' => 'validation.invalid_type', 'params' => ['type' => 'boolean']]],
            $this->codesAndParams(),
        );
    }

    /**
     * The contractor list is a search only, as the contractor field of the forms: there is no list of all
     * contractors, so a missing or empty search text is refused. A blank one: testBlankSearchFiltersGetOneViolation.
     * NotBlank has no own message here, so the code is the Symfony error name (see ViolationCodes).
     *
     * @param array{code: string, params: array<string, string>} $expected
     */
    #[DataProvider('missingOrEmptyContractorSearchTexts')]
    public function testContractorSearchWithoutTextIsAViolation(string $uri, array $expected): void
    {
        $this->client->request('GET', $uri, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertSame(['name' => $expected], $this->codesAndParams());
    }

    /**
     * @return iterable<string, array{string, array{code: string, params: array<string, string>}}>
     */
    public static function missingOrEmptyContractorSearchTexts(): iterable
    {
        yield 'missing' => ['/api/contractors', ['code' => 'validation.is_blank', 'params' => []]];
        yield 'empty' => ['/api/contractors?name=', ['code' => 'validation.is_blank', 'params' => []]];
    }

    /**
     * A new free-text field must be protected too, or it silently loses everything after a NUL character. Fields
     * listed here accept only a fixed format or an existing code, so a cut value is refused or stores nothing new.
     */
    public function testEveryWritableTextFieldRejectsTheNullCharacter(): void
    {
        $fixedFormat = [
            'amount', 'amountFrom', 'amountTo', 'ounces', 'pricePln', 'rateToPln',
            'operationDate', 'priceDate', 'rateDate', 'currencyCode',
        ];
        $unprotected = [];

        foreach (glob(__DIR__.'/../../src/ApiResource/*.php') ?: [] as $file) {
            $class = 'App\\ApiResource\\'.basename($file, '.php');
            self::assertTrue(class_exists($class));
            $operations = (new \ReflectionClass($class))->getAttributes(ApiResource::class)[0]->newInstance()
                ->getOperations();
            foreach (array_unique(self::writtenClasses($class, $operations ?? [])) as $written) {
                $unprotected = [...$unprotected, ...self::unprotectedTextFields($written, $fixedFormat)];
            }
        }

        self::assertSame([], $unprotected);
    }

    /**
     * The classes the writes of a resource fill from the request: the input class of a POST or a PATCH that has one
     * (input:), the resource itself otherwise. A write with input: false reads no request.
     *
     * @param class-string     $class
     * @param iterable<object> $operations
     *
     * @return list<class-string>
     */
    private static function writtenClasses(string $class, iterable $operations): array
    {
        $written = [];
        foreach ($operations as $operation) {
            if (!$operation instanceof Post && !$operation instanceof Patch) {
                continue;
            }
            $input = $operation->getInput();
            if (false === $input) {
                continue;
            }
            $inputClass = is_array($input) ? ($input['class'] ?? null) : $input;
            $written[] = is_string($inputClass) && class_exists($inputClass) ? $inputClass : $class;
        }

        return $written;
    }

    /**
     * @param class-string $class
     * @param list<string> $fixedFormat
     *
     * @return list<string>
     */
    private static function unprotectedTextFields(string $class, array $fixedFormat): array
    {
        $unprotected = [];
        foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $type = $property->getType();
            $apiProperty = $property->getAttributes(ApiProperty::class)[0] ?? null;
            if (
                !$type instanceof \ReflectionNamedType
                || 'string' !== $type->getName()
                || false === $apiProperty?->newInstance()->isWritable()
                || in_array($property->getName(), $fixedFormat, true)
                || [] !== $property->getAttributes(NoNullCharacter::class)
            ) {
                continue;
            }

            $unprotected[] = $class.'::$'.$property->getName();
        }

        return $unprotected;
    }

    public function testWrongTypeGetsAGenericCode(): void
    {
        $this->postTransfer(['fromAccountId' => 'abc']);

        self::assertSame(
            ['fromAccountId' => ['code' => 'validation.invalid_type', 'params' => ['type' => 'number|null']]],
            $this->codesAndParams(),
        );
        self::assertSame(
            'fromAccountId: This value should be of type number|null.',
            self::stringAt(self::decodeObject((string) $this->client->getResponse()->getContent()), 'detail'),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('wrongTypes')]
    public function testWrongTypeNamesTheExpectedJsonType(
        string $uri,
        array $payload,
        string $field,
        string $type,
    ): void {
        $this->send('POST', $uri, $payload);

        self::assertSame(
            ['code' => 'validation.invalid_type', 'params' => ['type' => $type]],
            $this->codesAndParams()[$field] ?? null,
        );
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string, string}>
     */
    public static function wrongTypes(): iterable
    {
        yield 'day' => [self::FIXED_EXPENSES, ['day' => 'x'], 'day', 'number|null'];
        yield 'text field' => ['/api/contractors', ['name' => 5], 'name', 'string|null'];
        yield 'amount' => [self::FIXED_EXPENSES, ['amount' => 5], 'amount', 'string|null'];
    }

    #[DataProvider('wrongConfirmedValues')]
    public function testWrongTypeOnAFieldWithoutConstraintsIsAViolation(mixed $confirmed): void
    {
        $countBefore = $this->rowCounts();

        $this->send('POST', '/api/account_operations', ['confirmed' => $confirmed] + $this->validOperation());

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            ['confirmed' => ['code' => 'validation.invalid_type', 'params' => ['type' => 'boolean']]],
            $this->codesAndParams(),
        );
        self::assertSame($countBefore, $this->rowCounts());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function wrongConfirmedValues(): iterable
    {
        yield 'text' => ['x'];
        yield 'null' => [null];
        yield 'number' => [1];
    }

    public function testEveryWrongTypeIsReportedAtOnce(): void
    {
        $this->send('POST', self::FIXED_EXPENSES, ['day' => 'x', 'amount' => 5, 'description' => 5]);

        self::assertSame(
            [
                'day' => ['code' => 'validation.invalid_type', 'params' => ['type' => 'number|null']],
                'amount' => ['code' => 'validation.invalid_type', 'params' => ['type' => 'string|null']],
                'description' => ['code' => 'validation.invalid_type', 'params' => ['type' => 'string|null']],
            ],
            $this->codesAndParams(),
        );
    }

    public function testWrongTypeFromAConstraintNamesTheExpectedType(): void
    {
        $this->send('POST', '/api/transfers', [
            'fromAccountId' => $this->accountId('Bank1-ROR-PLN'),
            'toAccountId' => $this->accountId('Bank1-WAK-CHF'),
            'amountTo' => 5,
        ]);

        self::assertSame(
            ['code' => 'validation.invalid_type', 'params' => ['type' => 'string']],
            $this->codesAndParams()['amountTo'] ?? null,
        );
    }

    public function testEveryApiRouteIsEnglishWhateverTheDefaultLocale(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $apiRoutes = 0;
        foreach ($router->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/api')) {
                continue;
            }

            ++$apiRoutes;
            self::assertSame('en', $route->getDefault('_locale'), $name);
        }

        self::assertGreaterThan(10, $apiRoutes);
    }

    /**
     * @return array<string, array{code: mixed, params: mixed}>
     */
    private function codesAndParams(): array
    {
        // A GET has no content: its query parameters are refused with 400, content with 422 (RFC 9110).
        self::assertResponseStatusCodeSame('GET' === $this->client->getRequest()->getMethod() ? 400 : 422);
        $violations = self::fieldErrors(self::decodeObject((string) $this->client->getResponse()->getContent()));

        $result = [];
        foreach ($violations as $violation) {
            self::assertIsString($violation['propertyPath'] ?? null);
            $result[$violation['propertyPath']] = [
                'code' => $violation['code'] ?? null,
                'params' => $violation['params'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postTransfer(array $payload, string $accept = 'application/json'): void
    {
        $this->client->request('POST', '/api/transfers', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => $accept,
        ], content: json_encode((object) $payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(string $method, string $uri, array $payload): void
    {
        $type = 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json';
        $this->client->request($method, $this->withOwnHousehold($uri), server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt(),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => $type,
        ], content: json_encode((object) $payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function validOperation(): array
    {
        $account = $this->account('Bank1-ROR-PLN');

        return [
            'accountId' => $account->getId(),
            'contractorName' => 'Valid operation',
            'operationDate' => '2026-05-05',
            'amount' => '-1.00',
        ];
    }

    /**
     * @param array<string, mixed> $contractor
     *
     * @return array<string, mixed>
     */
    private function withExistingId(array $contractor, Contractor $existing): array
    {
        if ('existing' === ($contractor['contractorId'] ?? null)) {
            $contractor['contractorId'] = $existing->getId();
        }

        return $contractor;
    }

    /**
     * @return array<string, array<string, mixed>> create payloads without a contractor, by resource address
     */
    private function validContractorlessPayloads(): array
    {
        $operation = $this->validOperation();
        unset($operation['contractorName']);

        return [
            '/api/account_operations' => $operation,
            self::FIXED_EXPENSES => ['day' => 5, 'amount' => '-1.00'],
        ];
    }

    /**
     * @return list<string> addresses of one record of each resource using the contractor
     */
    private function recordsWithContractor(Contractor $contractor): array
    {
        $uris = [];
        foreach ($this->validContractorlessPayloads() as $uri => $valid) {
            $this->send('POST', $uri, ['contractorId' => $contractor->getId()] + $valid);
            self::assertResponseStatusCodeSame(201);
            $uris[] = (string) $this->client->getResponse()->headers->get('Location');
        }

        return $uris;
    }

    /**
     * @return array<string, mixed> property path => code
     */
    private function violationCodes(): array
    {
        return array_map(static fn (array $row): mixed => $row['code'], $this->codesAndParams());
    }

    private function accountId(string $accountNumber): int
    {
        return (int) $this->account($accountNumber)->getId();
    }

    /**
     * @return array<class-string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];
        foreach ([Contractor::class, AccountOperation::class, FixedExpense::class, GoldAsset::class] as $class) {
            $counts[$class] = $this->em()->getRepository($class)->count([]);
        }

        return $counts;
    }
}
