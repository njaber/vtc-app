<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209155039 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rappels de course et relances de factures';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE invoice ADD reminder_count INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE invoice ADD last_reminder_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE ride ADD reminder_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE invoice DROP reminder_count');
        $this->addSql('ALTER TABLE invoice DROP last_reminder_at');
        $this->addSql('ALTER TABLE ride DROP reminder_sent_at');
    }
}
