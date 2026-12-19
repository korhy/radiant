<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * List items were typed with their own "•": the template now draws the bullet.
 */
final class Version20261219213000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove the bullets typed by hand in the descriptions';
    }

    public function up(Schema $schema): void
    {
        foreach (['experience', 'personal_project'] as $table) {
            $this->addSql(\sprintf("UPDATE %s SET description = regexp_replace(description, '(<li[^>]*>)\\s*•\\s*', '\\1', 'g') WHERE description LIKE '%%•%%'", $table));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['experience', 'personal_project'] as $table) {
            $this->addSql(\sprintf("UPDATE %s SET description = regexp_replace(description, '(<li[^>]*>)', '\\1• ', 'g')", $table));
        }
    }
}
