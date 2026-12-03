<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\BlankStringGuardTrait;
use App\Entity\Trait\TimestampTrait;
use App\Repository\AccountRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AccountRepository::class)]
#[ORM\Table(name: 'account')]
#[ORM\Index(name: 'idx_account_bank', columns: ['bank_id'])]
#[ORM\Index(name: 'idx_account_currency', columns: ['currency_code'])]
#[ORM\Index(name: 'idx_account_account_type', columns: ['account_type_id'])]
#[ORM\Index(name: 'idx_account_household', columns: ['household_id'])]
#[ORM\UniqueConstraint(
    name: 'uniq_bank_account_number',
    columns: ['bank_id', 'account_number']
)]
#[ORM\UniqueConstraint(
    name: 'uniq_account_main_per_household',
    columns: ['household_id'],
    options: ['where' => '(is_main = true)']
)]
class Account
{
    use TimestampTrait;
    use BlankStringGuardTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\ManyToOne(inversedBy: 'accounts')]
    #[ORM\JoinColumn(name: 'bank_id', nullable: false, onDelete: 'RESTRICT')]
    private Bank $bank;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'currency_code', referencedColumnName: 'code', nullable: false, onDelete: 'RESTRICT')]
    private Currency $currency;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_type_id', nullable: false, onDelete: 'RESTRICT')]
    private AccountType $type;

    #[ORM\Column(name: 'account_number', length: 50)]
    private string $accountNumber;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $hidden = false;

    #[ORM\Column(name: 'is_main', type: 'boolean', options: ['default' => false])]
    private bool $isMain = false;

    /**
     * The place of the account in the summary list (AccountBalanceReportRepository): lower numbers first, then the
     * accounts without one by account number. Set by hand in the database; the app only sorts by it.
     */
    #[ORM\Column(name: 'sort_order', type: 'integer', nullable: true)]
    private ?int $sortOrder = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'household_id', nullable: false, onDelete: 'RESTRICT')]
    private Household $household;

    public function __construct(
        Bank $bank,
        Currency $currency,
        AccountType $type,
        string $accountNumber,
        Household $household,
    ) {
        $this->bank = $bank;
        $this->currency = $currency;
        $this->type = $type;
        $this->household = $household;
        self::assertNotBlank($accountNumber, 'Account number');
        $this->accountNumber = $accountNumber;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getBank(): Bank
    {
        return $this->bank;
    }

    public function getBankName(): string
    {
        return $this->bank->getName();
    }

    public function getCurrency(): Currency
    {
        return $this->currency;
    }

    public function getCurrencyCode(): string
    {
        return $this->currency->getCode();
    }

    public function getType(): AccountType
    {
        return $this->type;
    }

    public function getTypeName(): string
    {
        return $this->type->getName();
    }

    public function getAccountNumber(): string
    {
        return $this->accountNumber;
    }

    public function getDisplayLabel(): string
    {
        return $this->bank->getName().' / '.$this->type->getName().' / '.$this->currency->getCode().' / '
            .$this->accountNumber;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): void
    {
        $this->hidden = $hidden;
    }

    public function isMain(): bool
    {
        return $this->isMain;
    }

    /**
     * Outside of fixtures/tests building a fresh account from scratch, use
     * AccountRepository::setAsMainAccount() instead of calling this with
     * true directly — it's the one place responsible for unsetting the
     * previous main account of the household first, so each household keeps
     * at most one main account (also enforced in the database by the
     * uniq_account_main_per_household partial unique index).
     */
    public function setMain(bool $isMain): void
    {
        $this->isMain = $isMain;
    }

    public function getHousehold(): Household
    {
        return $this->household;
    }

    public function getHouseholdName(): string
    {
        return $this->household->getName();
    }
}
