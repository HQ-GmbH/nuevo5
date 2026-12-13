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

declare(strict_types=1);

/*
 * Catalogue of the nuevo5 demo data (command nuevo5:demodata:install).
 *
 * All names are invented. Manufacturers, products and texts do not refer to real brands, companies or people.
 * Texts: "de" is written to the default shop, "en" to a language shop with locale en_GB (if one exists).
 * Prices are gross prices of the customer group EK; taxRate must exist in s_core_tax (otherwise the default
 * tax rate is used). Images are file names in engine/Nuevo5/DemoData/images/ (see build/demodata/generate-images.php).
 *
 * Structure: see Nuevo5\DemoData\DemoDataCatalog.
 */

return [
    'manufacturers' => [
        'tannolin' => [
            'name' => 'Tannolin Haushaltswaren',
            'description' => [
                'de' => '<p>Fiktiver Hersteller der nuevo5-Demodaten für Küche und Wohnen.</p>',
                'en' => '<p>Fictitious manufacturer of the nuevo5 demo data for kitchen and living.</p>',
            ],
        ],
        'brisolo' => [
            'name' => 'Brisolo Studio',
            'description' => [
                'de' => '<p>Fiktiver Hersteller der nuevo5-Demodaten für Büro und Freizeit.</p>',
                'en' => '<p>Fictitious manufacturer of the nuevo5 demo data for office and leisure.</p>',
            ],
        ],
        'feldkant' => [
            'name' => 'Feldkant Gartenbedarf',
            'description' => [
                'de' => '<p>Fiktiver Hersteller der nuevo5-Demodaten für Garten und Balkon.</p>',
                'en' => '<p>Fictitious manufacturer of the nuevo5 demo data for garden and balcony.</p>',
            ],
        ],
    ],

    'categories' => [
        'kitchen' => ['name' => ['de' => 'Küche', 'en' => 'Kitchen']],
        'living' => ['name' => ['de' => 'Wohnen', 'en' => 'Living']],
        'office' => ['name' => ['de' => 'Büro', 'en' => 'Office']],
        'garden' => ['name' => ['de' => 'Garten', 'en' => 'Garden']],
        'leisure' => ['name' => ['de' => 'Freizeit', 'en' => 'Leisure']],
    ],

    'propertyGroup' => [
        'name' => ['de' => 'nuevo5 Demo-Eigenschaften', 'en' => 'nuevo5 demo properties'],
        'option' => ['de' => 'Material', 'en' => 'Material'],
    ],

    'articles' => [
        // Kitchen
        [
            'number' => 'N5-1001',
            'category' => 'kitchen',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Wasserkessel Senfgelb', 'en' => 'Kettle mustard yellow'],
            'description' => [
                'de' => 'Emaillierter Wasserkessel mit 1,8 Litern Inhalt für alle Herdarten.',
                'en' => 'Enamelled kettle with a capacity of 1.8 litres for all types of hob.',
            ],
            'descriptionLong' => [
                'de' => '<p>Der Wasserkessel aus emailliertem Stahl fasst 1,8 Liter und eignet sich für Gas-, Elektro- und Induktionsherde. Der hitzebeständige Bügelgriff bleibt beim Kochen kühl.</p><p>Pflege: mit warmem Wasser ausspülen, nicht in die Spülmaschine geben.</p>',
                'en' => '<p>The kettle made of enamelled steel holds 1.8 litres and is suitable for gas, electric and induction hobs. The heat-resistant handle stays cool while boiling.</p><p>Care: rinse with warm water, not dishwasher safe.</p>',
            ],
            'price' => 49.90,
            'taxRate' => 19.0,
            'stock' => 35,
            'weight' => 1.4,
            'material' => ['de' => 'Emaillierter Stahl', 'en' => 'Enamelled steel'],
            'images' => ['nuevo5-demo-wasserkessel.jpg'],
            'similar' => ['N5-1004'],
            'related' => ['N5-1002'],
            'highlight' => true,
        ],
        [
            'number' => 'N5-1002',
            'category' => 'kitchen',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Keramikbecher, 2er-Set', 'en' => 'Ceramic mugs, set of 2'],
            'description' => [
                'de' => 'Zwei handgefertigte Becher aus Steinzeug mit je 350 ml Inhalt.',
                'en' => 'Two handmade stoneware mugs with a capacity of 350 ml each.',
            ],
            'descriptionLong' => [
                'de' => '<p>Die Becher aus glasiertem Steinzeug liegen gut in der Hand und halten Getränke lange warm. Jedes Stück ist ein Unikat, kleine Farbabweichungen sind gewollt.</p><p>Spülmaschinen- und mikrowellengeeignet.</p>',
                'en' => '<p>The glazed stoneware mugs sit comfortably in the hand and keep drinks warm for a long time. Each piece is unique, small variations in colour are intended.</p><p>Dishwasher and microwave safe.</p>',
            ],
            'price' => 24.90,
            'taxRate' => 19.0,
            'stock' => 60,
            'weight' => 0.8,
            'material' => ['de' => 'Keramik', 'en' => 'Ceramics'],
            'images' => ['nuevo5-demo-keramikbecher.jpg'],
            'similar' => ['N5-1005'],
            'related' => ['N5-1001'],
        ],
        [
            'number' => 'N5-1003',
            'category' => 'kitchen',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Schneidebrett aus Eiche', 'en' => 'Oak cutting board'],
            'description' => [
                'de' => 'Massives Schneidebrett aus geölter Eiche, 40 × 25 cm.',
                'en' => 'Solid cutting board made of oiled oak, 40 × 25 cm.',
            ],
            'descriptionLong' => [
                'de' => '<p>Das Brett aus massivem Eichenholz schont Messerklingen und lässt sich am Griff aufhängen. Die Oberfläche ist mit lebensmittelechtem Öl behandelt.</p><p>Nach Gebrauch von Hand reinigen und gelegentlich nachölen.</p>',
                'en' => '<p>The board made of solid oak is gentle on knife blades and can be hung up by its handle. The surface is treated with food-safe oil.</p><p>Clean by hand after use and re-oil occasionally.</p>',
            ],
            'price' => 34.50,
            'taxRate' => 19.0,
            'stock' => 25,
            'weight' => 1.1,
            'material' => ['de' => 'Holz', 'en' => 'Wood'],
            'images' => ['nuevo5-demo-schneidebrett.jpg'],
            'similar' => ['N5-1005'],
            'related' => ['N5-1004'],
        ],
        [
            'number' => 'N5-1004',
            'category' => 'kitchen',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Gusseisenpfanne 28 cm', 'en' => 'Cast iron pan 28 cm'],
            'description' => [
                'de' => 'Vorgeölte Pfanne aus Gusseisen für scharfes Anbraten.',
                'en' => 'Pre-seasoned cast iron pan for searing.',
            ],
            'descriptionLong' => [
                'de' => '<p>Gusseisen speichert die Wärme gleichmäßig und eignet sich für Herd, Backofen und Grill. Die Pfanne ist bereits eingebrannt und sofort einsatzbereit.</p><p>Nicht in die Spülmaschine geben, nach dem Spülen gut trocknen.</p>',
                'en' => '<p>Cast iron retains heat evenly and is suitable for hob, oven and grill. The pan is already seasoned and ready to use.</p><p>Not dishwasher safe, dry well after washing.</p>',
            ],
            'price' => 59.00,
            'pseudoPrice' => 69.00,
            'taxRate' => 19.0,
            'stock' => 18,
            'weight' => 2.9,
            'material' => ['de' => 'Gusseisen', 'en' => 'Cast iron'],
            'images' => ['nuevo5-demo-pfanne.jpg'],
            'similar' => ['N5-1001'],
            'related' => ['N5-1003'],
        ],
        [
            'number' => 'N5-1005',
            'category' => 'kitchen',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Vorratsglas mit Holzdeckel', 'en' => 'Storage jar with wooden lid'],
            'description' => [
                'de' => 'Vorratsglas mit 1,5 Litern Inhalt und dicht schließendem Deckel.',
                'en' => 'Storage jar with a capacity of 1.5 litres and a tight-fitting lid.',
            ],
            'descriptionLong' => [
                'de' => '<p>Das Glas hält Nudeln, Linsen oder Müsli trocken und frisch. Der Deckel aus Akazienholz hat einen Dichtring aus Silikon.</p><p>Glas spülmaschinengeeignet, Deckel von Hand reinigen.</p>',
                'en' => '<p>The jar keeps pasta, lentils or muesli dry and fresh. The acacia wood lid has a silicone seal.</p><p>Glass dishwasher safe, clean the lid by hand.</p>',
            ],
            'price' => 12.90,
            'taxRate' => 19.0,
            'stock' => 80,
            'weight' => 0.9,
            'material' => ['de' => 'Glas', 'en' => 'Glass'],
            'images' => ['nuevo5-demo-vorratsglas.jpg'],
            'similar' => ['N5-1002'],
            'related' => ['N5-1003'],
        ],

        // Living
        [
            'number' => 'N5-2001',
            'category' => 'living',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Leinenkissen', 'en' => 'Linen cushion'],
            'description' => [
                'de' => 'Kissen mit Bezug aus gewaschenem Leinen, in drei Farben und zwei Größen.',
                'en' => 'Cushion with a cover made of washed linen, in three colours and two sizes.',
            ],
            'descriptionLong' => [
                'de' => '<p>Der Bezug aus gewaschenem Leinen ist weich und atmungsaktiv. Die Füllung lässt sich über einen verdeckten Reißverschluss herausnehmen.</p><p>Bezug bei 40 °C waschbar.</p>',
                'en' => '<p>The cover made of washed linen is soft and breathable. The filling can be removed through a concealed zip.</p><p>Cover washable at 40 °C.</p>',
            ],
            'price' => 29.90,
            'taxRate' => 19.0,
            'stock' => 20,
            'weight' => 0.6,
            'material' => ['de' => 'Leinen', 'en' => 'Linen'],
            'images' => ['nuevo5-demo-kissen-sand.jpg', 'nuevo5-demo-kissen-salbei.jpg', 'nuevo5-demo-kissen-taubenblau.jpg'],
            'similar' => ['N5-2005'],
            'related' => ['N5-2003'],
            'highlight' => true,
            'configurator' => [
                'groups' => [
                    [
                        'name' => ['de' => 'Bezugsfarbe', 'en' => 'Cover colour'],
                        'options' => [
                            ['de' => 'Sand', 'en' => 'Sand'],
                            ['de' => 'Salbei', 'en' => 'Sage'],
                            ['de' => 'Taubenblau', 'en' => 'Dove blue'],
                        ],
                    ],
                    [
                        'name' => ['de' => 'Kissenmaß', 'en' => 'Cushion size'],
                        'options' => [
                            ['de' => '40 × 40 cm', 'en' => '40 × 40 cm'],
                            ['de' => '50 × 50 cm', 'en' => '50 × 50 cm'],
                        ],
                    ],
                ],
                // The first variant is the main variant and uses the number of the article.
                'variants' => [
                    ['number' => 'N5-2001', 'options' => ['Sand', '40 × 40 cm'], 'price' => 29.90, 'stock' => 20],
                    ['number' => 'N5-2001.2', 'options' => ['Sand', '50 × 50 cm'], 'price' => 36.90, 'stock' => 12],
                    ['number' => 'N5-2001.3', 'options' => ['Salbei', '40 × 40 cm'], 'price' => 29.90, 'stock' => 18],
                    ['number' => 'N5-2001.4', 'options' => ['Salbei', '50 × 50 cm'], 'price' => 36.90, 'stock' => 9],
                    ['number' => 'N5-2001.5', 'options' => ['Taubenblau', '40 × 40 cm'], 'price' => 29.90, 'stock' => 15],
                    ['number' => 'N5-2001.6', 'options' => ['Taubenblau', '50 × 50 cm'], 'price' => 36.90, 'stock' => 0],
                ],
                // Image => option of the first group, so every variant shows its colour.
                'imageOptions' => [
                    'nuevo5-demo-kissen-sand.jpg' => 'Sand',
                    'nuevo5-demo-kissen-salbei.jpg' => 'Salbei',
                    'nuevo5-demo-kissen-taubenblau.jpg' => 'Taubenblau',
                ],
            ],
        ],
        [
            'number' => 'N5-2002',
            'category' => 'living',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Stehleuchte mit Dreibein', 'en' => 'Tripod floor lamp'],
            'description' => [
                'de' => 'Stehleuchte mit Holzbeinen und Schirm aus Baumwolle, 150 cm hoch.',
                'en' => 'Floor lamp with wooden legs and a cotton shade, 150 cm high.',
            ],
            'descriptionLong' => [
                'de' => '<p>Das Dreibein aus Buchenholz steht sicher, der Schirm aus Baumwolle sorgt für warmes, blendfreies Licht. Fassung E27, Leuchtmittel nicht im Lieferumfang.</p><p>Mit Fußschalter im Kabel.</p>',
                'en' => '<p>The beech wood tripod stands securely, the cotton shade gives warm, glare-free light. E27 socket, bulb not included.</p><p>With foot switch in the cable.</p>',
            ],
            'price' => 119.00,
            'taxRate' => 19.0,
            'stock' => 8,
            'weight' => 4.2,
            'material' => ['de' => 'Holz', 'en' => 'Wood'],
            'images' => ['nuevo5-demo-stehleuchte.jpg'],
            'similar' => ['N5-3002'],
            'related' => ['N5-2005'],
        ],
        [
            'number' => 'N5-2003',
            'category' => 'living',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Bauchige Vase Blaugrau', 'en' => 'Round vase blue grey'],
            'description' => [
                'de' => 'Vase aus glasierter Keramik, 24 cm hoch, für Sträuße und Zweige.',
                'en' => 'Vase made of glazed ceramics, 24 cm high, for bouquets and branches.',
            ],
            'descriptionLong' => [
                'de' => '<p>Die bauchige Form gibt Blumen Halt, der schmale Hals hält auch einzelne Stiele aufrecht. Innen wasserdicht glasiert.</p>',
                'en' => '<p>The round shape gives flowers support, the narrow neck keeps single stems upright. Glazed watertight inside.</p>',
            ],
            'price' => 27.50,
            'taxRate' => 19.0,
            'stock' => 30,
            'weight' => 1.0,
            'material' => ['de' => 'Keramik', 'en' => 'Ceramics'],
            'images' => ['nuevo5-demo-vase.jpg'],
            'similar' => ['N5-4002'],
            'related' => ['N5-2001'],
        ],
        [
            'number' => 'N5-2004',
            'category' => 'living',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Wanduhr mit Holzrahmen', 'en' => 'Wall clock with wooden frame'],
            'description' => [
                'de' => 'Lautlose Wanduhr mit 30 cm Durchmesser und Rahmen aus Esche.',
                'en' => 'Silent wall clock with a diameter of 30 cm and an ash frame.',
            ],
            'descriptionLong' => [
                'de' => '<p>Das schleichende Uhrwerk tickt nicht und eignet sich daher auch für Schlafzimmer. Betrieb mit einer Batterie AA, nicht im Lieferumfang.</p>',
                'en' => '<p>The sweep movement does not tick and is therefore also suitable for bedrooms. Runs on one AA battery, not included.</p>',
            ],
            'price' => 39.00,
            'taxRate' => 19.0,
            'stock' => 22,
            'weight' => 0.7,
            'material' => ['de' => 'Holz', 'en' => 'Wood'],
            'images' => ['nuevo5-demo-wanduhr.jpg'],
            'similar' => ['N5-2003'],
            'related' => ['N5-2002'],
        ],
        [
            'number' => 'N5-2005',
            'category' => 'living',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Wolldecke kariert', 'en' => 'Checked wool blanket'],
            'description' => [
                'de' => 'Weiche Decke aus Schurwolle mit Fransen, 130 × 180 cm.',
                'en' => 'Soft blanket made of virgin wool with fringes, 130 × 180 cm.',
            ],
            'descriptionLong' => [
                'de' => '<p>Die Decke aus reiner Schurwolle wärmt auf dem Sofa und im Garten. Das Karomuster ist eingewebt.</p><p>Lüften genügt meist, bei Bedarf im Wollprogramm waschen.</p>',
                'en' => '<p>The blanket made of pure virgin wool keeps you warm on the sofa and in the garden. The check pattern is woven in.</p><p>Airing is usually enough, wash on the wool programme if necessary.</p>',
            ],
            'price' => 79.00,
            'pseudoPrice' => 89.00,
            'taxRate' => 19.0,
            'stock' => 14,
            'weight' => 1.3,
            'material' => ['de' => 'Wolle', 'en' => 'Wool'],
            'images' => ['nuevo5-demo-wolldecke.jpg'],
            'similar' => ['N5-2001'],
            'related' => ['N5-5003'],
        ],

        // Office
        [
            'number' => 'N5-3001',
            'category' => 'office',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Notizbuch A5 gepunktet', 'en' => 'Dotted notebook A5'],
            'description' => [
                'de' => 'Notizbuch mit festem Einband, 192 Seiten, Lesebändchen und Gummiband.',
                'en' => 'Hardcover notebook with 192 pages, ribbon marker and elastic band.',
            ],
            'descriptionLong' => [
                'de' => '<p>Das gepunktete Papier mit 100 g/m² eignet sich für Notizen, Skizzen und Listen. Fadengeheftet, liegt aufgeschlagen flach.</p>',
                'en' => '<p>The dotted 100 gsm paper is suitable for notes, sketches and lists. Thread-bound, lies flat when opened.</p>',
            ],
            'price' => 14.90,
            'taxRate' => 7.0,
            'stock' => 120,
            'weight' => 0.4,
            'material' => ['de' => 'Papier', 'en' => 'Paper'],
            'images' => ['nuevo5-demo-notizbuch.jpg'],
            'similar' => ['N5-3003'],
            'related' => ['N5-3003'],
        ],
        [
            'number' => 'N5-3002',
            'category' => 'office',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Schreibtischleuchte Terrakotta', 'en' => 'Desk lamp terracotta'],
            'description' => [
                'de' => 'Gelenkleuchte aus Metall mit schwenkbarem Schirm.',
                'en' => 'Articulated metal lamp with a swivelling shade.',
            ],
            'descriptionLong' => [
                'de' => '<p>Arm und Schirm lassen sich frei einstellen, der schwere Fuß hält die Leuchte sicher. Fassung E14, Leuchtmittel nicht im Lieferumfang.</p>',
                'en' => '<p>Arm and shade can be adjusted freely, the heavy base keeps the lamp stable. E14 socket, bulb not included.</p>',
            ],
            'price' => 64.00,
            'taxRate' => 19.0,
            'stock' => 16,
            'weight' => 2.1,
            'material' => ['de' => 'Metall', 'en' => 'Metal'],
            'images' => ['nuevo5-demo-schreibtischleuchte.jpg'],
            'similar' => ['N5-2002'],
            'related' => ['N5-3005'],
        ],
        [
            'number' => 'N5-3003',
            'category' => 'office',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Stiftehalter mit Buntstiften', 'en' => 'Pen holder with coloured pencils'],
            'description' => [
                'de' => 'Stiftehalter aus Keramik mit fünf Buntstiften.',
                'en' => 'Ceramic pen holder with five coloured pencils.',
            ],
            'descriptionLong' => [
                'de' => '<p>Der Becher hält Stifte, Scheren und Lineale griffbereit. Die beiliegenden Buntstifte sind aus zertifiziertem Holz.</p>',
                'en' => '<p>The cup keeps pens, scissors and rulers within reach. The enclosed coloured pencils are made of certified wood.</p>',
            ],
            'price' => 19.90,
            'taxRate' => 19.0,
            'stock' => 45,
            'weight' => 0.5,
            'material' => ['de' => 'Keramik', 'en' => 'Ceramics'],
            'images' => ['nuevo5-demo-stiftehalter.jpg'],
            'similar' => ['N5-3004'],
            'related' => ['N5-3001'],
        ],
        [
            'number' => 'N5-3004',
            'category' => 'office',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Briefablage, zwei Fächer', 'en' => 'Letter tray, two compartments'],
            'description' => [
                'de' => 'Stapelbare Ablage für Papier bis DIN A4 aus pulverbeschichtetem Stahl.',
                'en' => 'Stackable tray for paper up to A4 made of powder-coated steel.',
            ],
            'descriptionLong' => [
                'de' => '<p>Zwei Fächer schaffen Ordnung auf dem Schreibtisch. Die Ablage lässt sich mit weiteren Ablagen derselben Serie stapeln.</p>',
                'en' => '<p>Two compartments keep the desk tidy. The tray can be stacked with further trays of the same series.</p>',
            ],
            'price' => 32.00,
            'taxRate' => 19.0,
            'stock' => 28,
            'weight' => 1.8,
            'material' => ['de' => 'Metall', 'en' => 'Metal'],
            'images' => ['nuevo5-demo-ablage.jpg'],
            'similar' => ['N5-3003'],
            'related' => ['N5-3001'],
        ],
        [
            'number' => 'N5-3005',
            'category' => 'office',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Laptopständer aus Aluminium', 'en' => 'Aluminium laptop stand'],
            'description' => [
                'de' => 'Klappbarer Ständer, hebt den Bildschirm auf Augenhöhe.',
                'en' => 'Foldable stand that raises the screen to eye level.',
            ],
            'descriptionLong' => [
                'de' => '<p>Der Ständer trägt Geräte bis 17 Zoll und lässt sich in sechs Stufen neigen. Gummierte Auflagen schützen vor Kratzern.</p>',
                'en' => '<p>The stand holds devices up to 17 inches and can be tilted in six steps. Rubberised pads protect against scratches.</p>',
            ],
            'price' => 44.90,
            'taxRate' => 19.0,
            'stock' => 33,
            'weight' => 1.2,
            'material' => ['de' => 'Metall', 'en' => 'Metal'],
            'images' => ['nuevo5-demo-laptopstaender.jpg'],
            'similar' => ['N5-3004'],
            'related' => ['N5-3002'],
        ],

        // Garden
        [
            'number' => 'N5-4001',
            'category' => 'garden',
            'manufacturer' => 'feldkant',
            'name' => ['de' => 'Gießkanne 5 Liter', 'en' => 'Watering can 5 litres'],
            'description' => [
                'de' => 'Gießkanne aus verzinktem Stahl mit abnehmbarer Brause.',
                'en' => 'Galvanised steel watering can with a removable rose.',
            ],
            'descriptionLong' => [
                'de' => '<p>Der lange Ausguss erreicht auch hintere Beete, die Brause verteilt das Wasser sanft. Lackiert, rostgeschützt.</p>',
                'en' => '<p>The long spout also reaches rear beds, the rose distributes the water gently. Painted, protected against rust.</p>',
            ],
            'price' => 36.00,
            'taxRate' => 19.0,
            'stock' => 24,
            'weight' => 1.6,
            'material' => ['de' => 'Metall', 'en' => 'Metal'],
            'images' => ['nuevo5-demo-giesskanne.jpg'],
            'similar' => ['N5-4003'],
            'related' => ['N5-4002'],
            'highlight' => true,
        ],
        [
            'number' => 'N5-4002',
            'category' => 'garden',
            'manufacturer' => 'feldkant',
            'name' => ['de' => 'Pflanztopf aus Terrakotta', 'en' => 'Terracotta plant pot'],
            'description' => [
                'de' => 'Frostfester Pflanztopf mit Abzugsloch, Durchmesser 22 cm.',
                'en' => 'Frost-resistant plant pot with drainage hole, diameter 22 cm.',
            ],
            'descriptionLong' => [
                'de' => '<p>Ton atmet und schützt Wurzeln vor Staunässe. Der Topf ist bei hohen Temperaturen gebrannt und daher frostfest.</p><p>Pflanze nicht im Lieferumfang.</p>',
                'en' => '<p>Clay breathes and protects roots from waterlogging. The pot is fired at high temperatures and therefore frost-resistant.</p><p>Plant not included.</p>',
            ],
            'price' => 18.50,
            'taxRate' => 19.0,
            'stock' => 70,
            'weight' => 2.0,
            'material' => ['de' => 'Terrakotta', 'en' => 'Terracotta'],
            'images' => ['nuevo5-demo-pflanztopf.jpg'],
            'similar' => ['N5-2003'],
            'related' => ['N5-4003'],
        ],
        [
            'number' => 'N5-4003',
            'category' => 'garden',
            'manufacturer' => 'feldkant',
            'name' => ['de' => 'Pflanzschaufel', 'en' => 'Hand trowel'],
            'description' => [
                'de' => 'Handschaufel aus Edelstahl mit Griff aus Eschenholz.',
                'en' => 'Stainless steel hand trowel with an ash wood handle.',
            ],
            'descriptionLong' => [
                'de' => '<p>Das spitz zulaufende Blatt dringt leicht in den Boden ein. Der Griff hat eine Bohrung zum Aufhängen.</p>',
                'en' => '<p>The pointed blade penetrates the soil easily. The handle has a hole for hanging.</p>',
            ],
            'price' => 16.90,
            'taxRate' => 19.0,
            'stock' => 50,
            'weight' => 0.3,
            'material' => ['de' => 'Edelstahl', 'en' => 'Stainless steel'],
            'images' => ['nuevo5-demo-pflanzschaufel.jpg'],
            'similar' => ['N5-4001'],
            'related' => ['N5-4002'],
        ],
        [
            'number' => 'N5-4004',
            'category' => 'garden',
            'manufacturer' => 'feldkant',
            'name' => ['de' => 'Vogelhaus zum Aufstellen', 'en' => 'Freestanding birdhouse'],
            'description' => [
                'de' => 'Nistkasten aus unbehandeltem Kiefernholz mit Pfahl.',
                'en' => 'Nesting box made of untreated pine with a post.',
            ],
            'descriptionLong' => [
                'de' => '<p>Das Einflugloch mit 32 mm Durchmesser passt für kleine Singvögel. Das Dach lässt sich zum Reinigen abnehmen.</p>',
                'en' => '<p>The entrance hole with a diameter of 32 mm suits small songbirds. The roof can be removed for cleaning.</p>',
            ],
            'price' => 42.00,
            'taxRate' => 19.0,
            'stock' => 12,
            'weight' => 2.5,
            'material' => ['de' => 'Holz', 'en' => 'Wood'],
            'images' => ['nuevo5-demo-vogelhaus.jpg'],
            'similar' => ['N5-4005'],
            'related' => ['N5-4001'],
        ],
        [
            'number' => 'N5-4005',
            'category' => 'garden',
            'manufacturer' => 'feldkant',
            'name' => ['de' => 'Solarlaterne', 'en' => 'Solar lantern'],
            'description' => [
                'de' => 'Laterne mit Solarmodul und warmweißer LED, bis zu acht Stunden Licht.',
                'en' => 'Lantern with solar panel and warm white LED, up to eight hours of light.',
            ],
            'descriptionLong' => [
                'de' => '<p>Das Solarmodul im Deckel lädt den Akku tagsüber, ein Dämmerungssensor schaltet das Licht abends ein. Spritzwassergeschützt.</p>',
                'en' => '<p>The solar panel in the lid charges the battery during the day, a twilight sensor switches the light on in the evening. Splash-proof.</p>',
            ],
            'price' => 29.00,
            'taxRate' => 19.0,
            'stock' => 40,
            'weight' => 0.9,
            'material' => ['de' => 'Metall', 'en' => 'Metal'],
            'images' => ['nuevo5-demo-solarlaterne.jpg'],
            'similar' => ['N5-2002'],
            'related' => ['N5-4004'],
        ],

        // Leisure
        [
            'number' => 'N5-5001',
            'category' => 'leisure',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Trinkflasche Edelstahl 750 ml', 'en' => 'Stainless steel bottle 750 ml'],
            'description' => [
                'de' => 'Doppelwandige Flasche, hält Getränke zwölf Stunden kalt oder warm.',
                'en' => 'Double-walled bottle, keeps drinks cold or warm for twelve hours.',
            ],
            'descriptionLong' => [
                'de' => '<p>Die vakuumisolierte Flasche ist auslaufsicher und frei von Weichmachern. Mit Tragebügel am Deckel.</p><p>Von Hand spülen.</p>',
                'en' => '<p>The vacuum-insulated bottle is leak-proof and free from plasticisers. With a carrying loop on the lid.</p><p>Wash by hand.</p>',
            ],
            'price' => 26.90,
            'taxRate' => 19.0,
            'stock' => 90,
            'weight' => 0.4,
            'material' => ['de' => 'Edelstahl', 'en' => 'Stainless steel'],
            'images' => ['nuevo5-demo-trinkflasche.jpg'],
            'similar' => ['N5-1002'],
            'related' => ['N5-5002'],
        ],
        [
            'number' => 'N5-5002',
            'category' => 'leisure',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Tagesrucksack 20 Liter', 'en' => 'Daypack 20 litres'],
            'description' => [
                'de' => 'Leichter Rucksack mit Fronttasche und gepolsterten Trägern.',
                'en' => 'Lightweight backpack with front pocket and padded straps.',
            ],
            'descriptionLong' => [
                'de' => '<p>Der Rucksack aus recyceltem Polyester ist wasserabweisend. Innen gibt es ein Fach für Geräte bis 15 Zoll, außen Seitenschlaufen für eine Flasche.</p>',
                'en' => '<p>The backpack made of recycled polyester is water-repellent. Inside there is a compartment for devices up to 15 inches, outside there are side loops for a bottle.</p>',
            ],
            'price' => 69.00,
            'taxRate' => 19.0,
            'stock' => 21,
            'weight' => 0.7,
            'material' => ['de' => 'Recyceltes Polyester', 'en' => 'Recycled polyester'],
            'images' => ['nuevo5-demo-rucksack.jpg'],
            'similar' => ['N5-5003'],
            'related' => ['N5-5001'],
            'highlight' => true,
        ],
        [
            'number' => 'N5-5003',
            'category' => 'leisure',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Gymnastikmatte mit Tragegurt', 'en' => 'Exercise mat with carrying strap'],
            'description' => [
                'de' => 'Rutschfeste Matte, 183 × 61 cm, 6 mm stark.',
                'en' => 'Non-slip mat, 183 × 61 cm, 6 mm thick.',
            ],
            'descriptionLong' => [
                'de' => '<p>Die Matte aus Naturkautschuk dämpft gut und rutscht auch auf glatten Böden nicht. Zwei Gurte halten sie gerollt zusammen.</p>',
                'en' => '<p>The natural rubber mat cushions well and does not slip, even on smooth floors. Two straps keep it rolled up.</p>',
            ],
            'price' => 39.90,
            'taxRate' => 19.0,
            'stock' => 26,
            'weight' => 2.3,
            'material' => ['de' => 'Naturkautschuk', 'en' => 'Natural rubber'],
            'images' => ['nuevo5-demo-yogamatte.jpg'],
            'similar' => ['N5-2005'],
            'related' => ['N5-5001'],
        ],
        [
            'number' => 'N5-5004',
            'category' => 'leisure',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Fernglas 8 × 32', 'en' => 'Binoculars 8 × 32'],
            'description' => [
                'de' => 'Kompaktes Fernglas mit achtfacher Vergrößerung und Trageriemen.',
                'en' => 'Compact binoculars with eightfold magnification and carrying strap.',
            ],
            'descriptionLong' => [
                'de' => '<p>Vergütete Linsen liefern ein helles Bild, die Gummiarmierung schützt vor Stößen. Geeignet für Wanderungen und Naturbeobachtung.</p>',
                'en' => '<p>Coated lenses deliver a bright image, the rubber armour protects against knocks. Suitable for hiking and nature watching.</p>',
            ],
            'price' => 89.00,
            'taxRate' => 19.0,
            'stock' => 10,
            'weight' => 0.5,
            'material' => ['de' => 'Metall', 'en' => 'Metal'],
            'images' => ['nuevo5-demo-fernglas.jpg'],
            'similar' => ['N5-5002'],
            'related' => ['N5-4004'],
        ],
    ],

    /*
     * Premium articles: free gifts the customer can choose in the basket from a basket value of "startprice" (gross,
     * default currency; s_addon_premiums). Like in the old demo data they have a normal price, which applies only if
     * the article is activated and bought on its own; as a premium the basket adds it for 0. They are created inactive
     * and without category, as usual for premium articles (see DemoDataInstaller::installPremiums()).
     */
    'premiums' => [
        [
            'number' => 'N5-9001',
            'manufacturer' => 'tannolin',
            'name' => ['de' => 'Korkuntersetzer, 4er-Set', 'en' => 'Cork coasters, set of 4'],
            'description' => [
                'de' => 'Vier runde Untersetzer aus Naturkork, Durchmesser 10 cm. Prämie ab 50 € Warenkorbwert.',
                'en' => 'Four round coasters made of natural cork, diameter 10 cm. Free gift from a basket value of 50 €.',
            ],
            'descriptionLong' => [
                'de' => '<p>Die Untersetzer aus gepresstem Naturkork schützen Tisch und Arbeitsplatte vor Wasserrändern und Wärme.</p><p>Im Demoshop gibt es das Set ab einem Warenkorbwert von 50 € als Prämie gratis dazu.</p>',
                'en' => '<p>The coasters made of pressed natural cork protect tables and worktops from water rings and heat.</p><p>In the demo shop, the set is a free gift from a basket value of 50 €.</p>',
            ],
            'price' => 9.90,
            'taxRate' => 19.0,
            'stock' => 100,
            'weight' => 0.1,
            'material' => ['de' => 'Kork', 'en' => 'Cork'],
            'images' => ['nuevo5-demo-praemie-untersetzer.jpg'],
            'startprice' => 50.0,
        ],
        [
            'number' => 'N5-9002',
            'manufacturer' => 'brisolo',
            'name' => ['de' => 'Einkaufsbeutel aus Baumwolle', 'en' => 'Cotton shopping bag'],
            'description' => [
                'de' => 'Fester Beutel aus Baumwolle mit zwei langen Henkeln. Prämie ab 100 € Warenkorbwert.',
                'en' => 'Sturdy cotton bag with two long handles. Free gift from a basket value of 100 €.',
            ],
            'descriptionLong' => [
                'de' => '<p>Der Beutel aus fester Baumwolle trägt den Wocheneinkauf und lässt sich klein zusammenfalten. Die Henkel passen auch über die Schulter.</p><p>Im Demoshop gibt es den Beutel ab einem Warenkorbwert von 100 € als Prämie gratis dazu.</p>',
                'en' => '<p>The bag made of sturdy cotton carries the weekly shopping and folds up small. The handles also fit over the shoulder.</p><p>In the demo shop, the bag is a free gift from a basket value of 100 €.</p>',
            ],
            'price' => 12.90,
            'taxRate' => 19.0,
            'stock' => 80,
            'weight' => 0.2,
            'material' => ['de' => 'Baumwolle', 'en' => 'Cotton'],
            'images' => ['nuevo5-demo-praemie-baumwollbeutel.jpg'],
            'startprice' => 100.0,
        ],
        [
            'number' => 'N5-9003',
            'manufacturer' => 'feldkant',
            'name' => ['de' => 'Picknickdecke mit Tragegurt', 'en' => 'Picnic blanket with carrying strap'],
            'description' => [
                'de' => 'Karierte Decke mit wasserabweisender Unterseite, 140 × 170 cm. Prämie ab 250 € Warenkorbwert.',
                'en' => 'Checked blanket with a water-repellent underside, 140 × 170 cm. Free gift from a basket value of 250 €.',
            ],
            'descriptionLong' => [
                'de' => '<p>Die Oberseite aus Baumwolle ist weich, die beschichtete Unterseite hält Feuchtigkeit vom Rasen ab. Zusammengerollt hält ein Gurt mit Griff die Decke zusammen.</p><p>Im Demoshop gibt es die Decke ab einem Warenkorbwert von 250 € als Prämie gratis dazu.</p>',
                'en' => '<p>The cotton top is soft, the coated underside keeps moisture from the lawn away. When rolled up, a strap with a handle holds the blanket together.</p><p>In the demo shop, the blanket is a free gift from a basket value of 250 €.</p>',
            ],
            'price' => 39.90,
            'taxRate' => 19.0,
            'stock' => 40,
            'weight' => 0.9,
            'material' => ['de' => 'Baumwolle', 'en' => 'Cotton'],
            'images' => ['nuevo5-demo-praemie-picknickdecke.jpg'],
            'startprice' => 250.0,
        ],
    ],

    'emotion' => [
        'name' => 'nuevo5 Demo-Startseite',
        'banner' => 'nuevo5-demo-banner-startseite.jpg',
        'sliderTitle' => ['de' => 'Neu im Demoshop', 'en' => 'New in the demo shop'],
        'sliderArticles' => ['N5-1001', 'N5-2001', 'N5-2005', 'N5-3002', 'N5-4001', 'N5-4005', 'N5-5002', 'N5-5004'],
    ],

    'blog' => [
        'category' => ['de' => 'Ratgeber', 'en' => 'Guide'],
        'title' => ['de' => 'Balkongarten im Frühjahr', 'en' => 'Balcony garden in spring'],
        'shortDescription' => [
            'de' => 'Mit wenigen Handgriffen wird der Balkon zum kleinen Garten.',
            'en' => 'With a few simple steps, the balcony becomes a small garden.',
        ],
        'description' => [
            'de' => '<p>Sobald keine Nachtfröste mehr drohen, können Kräuter und Blumen ins Freie. Töpfe aus Terrakotta halten die Erde locker, ein Abzugsloch verhindert Staunässe.</p><p>Gegossen wird am besten morgens, dann trocknen die Blätter tagsüber ab. Eine Gießkanne mit Brause schont junge Pflanzen.</p><p>Dieser Beitrag gehört zu den Demodaten von nuevo5 und kann jederzeit entfernt werden.</p>',
            'en' => '<p>As soon as there is no longer a risk of night frost, herbs and flowers can go outside. Terracotta pots keep the soil loose, a drainage hole prevents waterlogging.</p><p>It is best to water in the morning, so the leaves dry during the day. A watering can with a rose is gentle on young plants.</p><p>This post is part of the nuevo5 demo data and can be removed at any time.</p>',
        ],
        'image' => 'nuevo5-demo-banner-garten.jpg',
        'articles' => ['N5-4001', 'N5-4002', 'N5-4003'],
    ],
];
