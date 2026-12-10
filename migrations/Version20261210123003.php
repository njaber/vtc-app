<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210123003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Majoration horaire figée sur la course';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ride ADD time_surcharge VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE ride ADD time_surcharge_percent SMALLINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ride DROP time_surcharge');
        $this->addSql('ALTER TABLE ride DROP time_surcharge_percent');
    }
}
