<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210090308 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notation des courses par les clients';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ride ADD rating_stars SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE ride ADD rating_comment TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE ride ADD rated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE ride ADD rating_requested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ride DROP rating_stars');
        $this->addSql('ALTER TABLE ride DROP rating_comment');
        $this->addSql('ALTER TABLE ride DROP rated_at');
        $this->addSql('ALTER TABLE ride DROP rating_requested_at');
    }
}
