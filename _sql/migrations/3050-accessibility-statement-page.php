<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Roadmap R5: template of the accessibility statement ("Erklärung zur Barrierefreiheit") as a shop page in the
 * footer group "Informationen" (bottom2). The structure follows § 14 Abs. 1 BFSG with Anlage 3 Nr. 1 BFSG
 * (general description, explanations for using the service, how the requirements are met, competent market
 * surveillance authority). The shop operator is responsible for the content and has to adapt the placeholders
 * in square brackets.
 *
 * New installations get the page active. On updates the page is created inactive, so that a live shop does not
 * show an unadapted template; the operator activates it after editing (Inhalte > Shopseiten).
 * The page is only created once (identified by its title); edited or deleted pages are not touched again.
 */
class Migrations_Migration3050 extends AbstractMigration
{
    public const TITLE = 'Erklärung zur Barrierefreiheit';

    public const HTML = <<<'HTML'
<p><strong>[Vorlage: Bitte alle Angaben in eckigen Klammern prüfen und anpassen und diesen Hinweis löschen. Die Inhalte verantworten Sie als Betreiberin oder Betreiber des Shops. Keine Rechtsberatung.]</strong></p>
<p>Diese Erklärung enthält die Informationen nach § 14 Absatz 1 in Verbindung mit Anlage 3 des Barrierefreiheitsstärkungsgesetzes (BFSG) zu unserem Onlineshop [Name des Shops, Internetadresse]. Stand: [Datum].</p>
<h2>Allgemeine Beschreibung der Dienstleistung</h2>
<p>[Name des Unternehmens] betreibt unter [Internetadresse] einen Onlineshop. Verbraucherinnen und Verbraucher können dort [Produkte, z. B. Bekleidung und Zubehör] ansehen, auswählen und kaufen und ein Kundenkonto anlegen. Eine Bestellung ist auch ohne Kundenkonto als Gast möglich. [Weitere Leistungen, z. B. Kontaktformular, Newsletter, Merkzettel]</p>
<h2>Erläuterungen zur Durchführung der Dienstleistung</h2>
<ol>
<li>Produkte finden Sie über die Suche oder die Kategorien im Hauptmenü. Auf jeder Seite führt ein Link „Zum Hauptinhalt springen“ direkt zum Inhalt.</li>
<li>Auf der Produktseite wählen Sie gegebenenfalls eine Variante und die Menge und legen das Produkt in den Warenkorb.</li>
<li>Im Warenkorb prüfen Sie Produkte, Mengen und Preise und gehen zur Kasse.</li>
<li>Sie melden sich mit Ihrem Kundenkonto an oder geben als Gast Ihre Adresse ein. Pflichtfelder sind mit einem Sternchen gekennzeichnet.</li>
<li>Sie wählen Zahlungs- und Versandart, prüfen die Bestellung, bestätigen die Allgemeinen Geschäftsbedingungen und schicken die Bestellung mit der Schaltfläche „Zahlungspflichtig bestellen“ ab. Sie erhalten eine Bestätigung per E-Mail.</li>
</ol>
<p>[Besonderheiten Ihres Shops ergänzen, z. B. Zahlungsarten mit Weiterleitung zu einem Zahlungsdienst und deren Barrierefreiheit]</p>
<h2>Wie die Barrierefreiheitsanforderungen erfüllt werden</h2>
<p>Der Onlineshop orientiert sich an den Erfolgskriterien der Stufen A und AA der Web Content Accessibility Guidelines (WCAG) 2.1, wie sie die Europäische Norm EN 301 549 für Webinhalte aufgreift, und an den Anforderungen der Verordnung zum Barrierefreiheitsstärkungsgesetz (BFSGV). Dazu gehören insbesondere:</p>
<ul>
<li>Bedienung aller Funktionen mit der Tastatur und sichtbarer Tastaturfokus,</li>
<li>Textalternativen für Bilder und eindeutige Namen für Schaltflächen und Formularfelder,</li>
<li>ausreichende Farbkontraste und Darstellung bei Vergrößerung bis 200 Prozent,</li>
<li>eine Seitenstruktur mit Überschriften und eine Sprungmarke zum Hauptinhalt.</li>
</ul>
<p>Geprüft wurde [Art der Prüfung, z. B. Selbstbewertung mit automatischen Tests und manueller Prüfung mit Tastatur, Screenreader und 200 Prozent Zoom] am [Datum].</p>
<h3>Nicht vollständig barrierefreie Inhalte</h3>
<p>[Bekannte Einschränkungen und Alternativen nennen, z. B. Produktbilder ohne beschreibenden Alternativtext, PDF-Dokumente, eingebundene Inhalte von Drittanbietern. Falls keine bekannt: diesen Abschnitt löschen.]</p>
<h2>Feedback und Kontakt</h2>
<p>Wenn Ihnen Barrieren auffallen oder Sie Informationen in einer anderen Form benötigen, erreichen Sie uns unter [E-Mail-Adresse], [Telefonnummer] oder [Postanschrift].</p>
<h2>Zuständige Marktüberwachungsbehörde</h2>
<p>Marktüberwachungsstelle der Länder für die Barrierefreiheit von Produkten und Dienstleistungen (MLBF), Anstalt öffentlichen Rechts<br>
Carl-Miller-Straße 6<br>
39112 Magdeburg<br>
Internet: www.mlbf-barrierefrei.de<br>
[Angaben vor der Veröffentlichung auf der Website der Behörde prüfen. Bieten Sie Ihre Dienstleistung auch in anderen Mitgliedstaaten der EU an, sind dort weitere Behörden zuständig.]</p>
HTML;

    public function up($modus)
    {
        if ((int) $this->fetchValue('SELECT COUNT(*) FROM `s_cms_static` WHERE `description` = :title', ['title' => self::TITLE]) > 0) {
            return;
        }

        $position = (int) $this->fetchValue("SELECT COALESCE(MAX(`position`), 0) + 1 FROM `s_cms_static` WHERE `grouping` LIKE '%bottom2%'", []);

        $this->addSql(sprintf(
            'INSERT INTO `s_cms_static` (`active`, `tpl1variable`, `tpl1path`, `tpl2variable`, `tpl2path`, `tpl3variable`, `tpl3path`,'
            . ' `description`, `html`, `grouping`, `position`, `link`, `target`, `parentID`, `page_title`, `meta_keywords`,'
            . ' `meta_description`, `changed`, `shop_ids`)'
            . " VALUES (%d, '', '', '', '', '', '', %s, %s, 'left|bottom2', %d, '', '', 0, '', '', '', NOW(), NULL)",
            $modus === self::MODUS_INSTALL ? 1 : 0,
            $this->connection->quote(self::TITLE),
            $this->connection->quote(self::HTML),
            $position
        ));
    }

    /**
     * @param array<string, string> $parameters
     */
    private function fetchValue(string $sql, array $parameters): string
    {
        $statement = $this->connection->prepare($sql);
        if ($statement === false || !$statement->execute($parameters)) {
            throw new RuntimeException('Could not read the shop pages.');
        }

        return (string) $statement->fetchColumn();
    }
}
