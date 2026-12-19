<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Version20260918083909 seeds a PDF that is no longer in the repository: without this, a new
 * database would show a download link leading to a 404. A CV uploaded in the admin is left alone.
 */
final class Version20261219210000 extends AbstractMigration
{
    private const LEGACY_CV = 'CV_Clement_BOUDINEL_Fullstack_PHP-Symfony.pdf';

    public function getDescription(): string
    {
        return 'Clear the reference to the CV formerly versioned in the repository';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE site_content SET cv_file_name = NULL, cv_original_name = NULL WHERE cv_file_name = ?', [self::LEGACY_CV]);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The PDF is no longer in the repository.');
    }
}
