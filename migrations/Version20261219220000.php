<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Deploy only after the release that stopped mapping this column: until then the running code
 * still selects it.
 */
final class Version20261219220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop experience.url, no longer mapped';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE experience DROP url');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE experience ADD url VARCHAR(255) DEFAULT NULL');
    }
}
