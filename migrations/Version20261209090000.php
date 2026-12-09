<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Plus aucun lien ecrit en dur en base :
 *  - notification.link ("/mes-trajets/conducteur/12") devient route + route_params (app_ride_driver, {"id": 12}) ;
 *  - user.avatar ne garde que le nom du fichier ("3f9c...e1.jpg"), l'URL est faite par asset() dans Twig.
 */
final class Version20261209090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notifications : route + parametres au lieu d\'un chemin. Avatars : nom de fichier au lieu d\'un chemin.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification ADD route VARCHAR(100) DEFAULT NULL, ADD route_params JSON DEFAULT NULL');

        // Reprise des anciens liens
        foreach ([
            '/mes-trajets/conducteur/' => 'app_ride_driver',
            '/mes-trajets/reservation/' => 'app_ride_passenger',
            '/profil/' => 'app_profile_show',
        ] as $prefix => $route) {
            $this->addSql(
                "UPDATE notification SET route = ?, route_params = JSON_OBJECT('id', CAST(SUBSTRING(link, ?) AS UNSIGNED)) WHERE link REGEXP ?",
                [$route, strlen($prefix) + 1, '^' . $prefix . '[0-9]+$'],
            );
        }
        $this->addSql("UPDATE notification SET route_params = JSON_OBJECT() WHERE route_params IS NULL");
        $this->addSql('ALTER TABLE notification CHANGE route_params route_params JSON NOT NULL, DROP link');

        $this->addSql("UPDATE user SET avatar = SUBSTRING_INDEX(avatar, '/', -1) WHERE avatar LIKE '/uploads/avatars/%'");
        $this->addSql("UPDATE user SET avatar = NULL WHERE avatar LIKE '%/%'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification ADD link VARCHAR(255) DEFAULT NULL');
        foreach ([
            'app_ride_driver' => '/mes-trajets/conducteur/',
            'app_ride_passenger' => '/mes-trajets/reservation/',
            'app_profile_show' => '/profil/',
        ] as $route => $prefix) {
            $this->addSql("UPDATE notification SET link = CONCAT(?, JSON_EXTRACT(route_params, '$.id')) WHERE route = ?", [$prefix, $route]);
        }
        $this->addSql('ALTER TABLE notification DROP route, DROP route_params');

        $this->addSql("UPDATE user SET avatar = CONCAT('/uploads/avatars/', avatar) WHERE avatar IS NOT NULL");
    }
}
