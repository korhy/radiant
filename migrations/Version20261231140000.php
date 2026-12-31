<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let an app link to an external URL and add the Planning Educ’ tile';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app ADD url VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE app ALTER route DROP NOT NULL');
        // The admin can reorder or add rows, so neither the last position nor a free slug is assumed.
        $this->addSql(<<<'SQL'
            INSERT INTO app (slug, label, url, position)
            SELECT 'gestion-bachelor', 'Planning Educ’', 'https://gestion-bachelor.clementboudinel.fr/', COALESCE(MAX(position), 0) + 1
            FROM app
            ON CONFLICT (slug) DO NOTHING
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM app WHERE route IS NULL');
        $this->addSql('ALTER TABLE app ALTER route SET NOT NULL');
        $this->addSql('ALTER TABLE app DROP url');
    }
}
