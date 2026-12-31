<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Flag apps under construction and add the Pharenos tile';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app ADD under_construction BOOLEAN DEFAULT false NOT NULL');
        // The admin can reorder or add rows, so neither the last position nor a free slug is assumed.
        $this->addSql(<<<'SQL'
            INSERT INTO app (slug, label, url, under_construction, position)
            SELECT 'pharenos', 'Pharenos', 'https://preprod-pharenos.clementboudinel.fr/', true, COALESCE(MAX(position), 0) + 1
            FROM app
            ON CONFLICT (slug) DO NOTHING
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM app WHERE slug = 'pharenos'");
        $this->addSql('ALTER TABLE app DROP under_construction');
    }
}
