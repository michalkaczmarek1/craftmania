<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Dodaje pola SEO (meta title, meta description) do tłumaczeń taksonów.
 */
final class Version20260816160434 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add meta_title and meta_description to sylius_taxon_translation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sylius_taxon_translation ADD meta_title VARCHAR(255) DEFAULT NULL, ADD meta_description VARCHAR(320) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sylius_taxon_translation DROP meta_title, DROP meta_description');
    }
}
