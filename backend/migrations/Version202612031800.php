<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version202612031800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Give every fixed expense a household and every household its own main account';
    }

    public function up(Schema $schema): void
    {
        // Every existing fixed expense is paid from our own money. The trigger enforce_exactly_two_households()
        // keeps exactly one household with is_own_funds = true, so the subquery always finds exactly one id.
        $this->addSql('ALTER TABLE fixed_expense ADD household_id INT DEFAULT NULL');
        $this->addSql('UPDATE fixed_expense SET household_id = (SELECT id FROM household WHERE is_own_funds = true)');
        $this->addSql('ALTER TABLE fixed_expense ALTER household_id SET NOT NULL');
        $this->addSql('ALTER TABLE fixed_expense ADD CONSTRAINT fk_fixed_expense_household
                FOREIGN KEY (household_id) REFERENCES household (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('CREATE INDEX idx_fixed_expense_household ON fixed_expense (household_id)');

        // At most one main account per household instead of one in the whole database. The current main account
        // stays the main account of its household; the other household has none until one of its accounts is marked.
        $this->addSql('DROP INDEX uniq_account_is_main');
        $this->addSql('CREATE UNIQUE INDEX uniq_account_main_per_household ON account (household_id)
            WHERE (is_main = true)');
    }

    public function down(Schema $schema): void
    {
        // Fails when more than one household has a main account by then: unmark all but one first.
        $this->addSql('DROP INDEX uniq_account_main_per_household');
        $this->addSql('CREATE UNIQUE INDEX uniq_account_is_main ON account (is_main) WHERE (is_main = true)');

        $this->addSql('ALTER TABLE fixed_expense DROP CONSTRAINT fk_fixed_expense_household');
        $this->addSql('DROP INDEX idx_fixed_expense_household');
        $this->addSql('ALTER TABLE fixed_expense DROP household_id');
    }
}
