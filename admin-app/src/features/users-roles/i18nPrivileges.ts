// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Names and explanations of the areas (ACL resources) and rights (privileges) in plain language; privileges.ts reads them
// by the names in the database. Without a text the page shows a readable form of the name.

const de = {
  rights: {
    group: {
      products: 'Artikel und Katalog',
      sales: 'Kunden und Bestellungen',
      content: 'Inhalte',
      marketing: 'Marketing',
      analysis: 'Zahlen und Auswertungen',
      settings: 'Einstellungen des Shops',
      system: 'System und Verwaltung',
      other: 'Weitere Bereiche und Plugins',
    },
    /** Rights that mean the same in every area */
    privilege: {
      read: 'Ansehen',
      create: 'Anlegen',
      update: 'Ändern',
      edit: 'Ändern',
      save: 'Anlegen und ändern',
      write: 'Anlegen und ändern',
      delete: 'Löschen',
      upload: 'Hochladen',
      export: 'Exportieren',
      import: 'Importieren',
    },
    area: {
      article: { label: 'Artikel', text: 'Artikel mit Preisen, Beständen, Bildern und Varianten bearbeiten' },
      articlelist: { label: 'Artikel-Übersicht', text: 'Liste aller Artikel mit gespeicherten Filtern, Schnell- und Massenbearbeitung', privilege: {
        createFilters: 'Filter anlegen',
        editFilters: 'Filter ändern',
        deleteFilters: 'Filter löschen',
        editSingleArticle: 'Einzelne Artikel in der Liste ändern',
        doMultiEdit: 'Viele Artikel auf einmal ändern',
        doBackup: 'Massenänderungen zurücknehmen',
        import: 'Artikel importieren',
        export: 'Artikel exportieren',
      } },
      category: { label: 'Kategorien', text: 'Aufbau und Inhalte der Kategorien im Shop' },
      supplier: { label: 'Hersteller', text: 'Hersteller mit Logo, Beschreibung und Pflichtangaben' },
      property: { label: 'Eigenschaften', text: 'Eigenschaften von Artikeln, nach denen Kunden filtern können' },
      productstream: { label: 'Product Streams', text: 'Artikelgruppen, die sich nach Regeln oder von Hand füllen' },
      vote: { label: 'Artikelbewertungen', text: 'Bewertungen von Kunden prüfen, freigeben und beantworten', privilege: {
        accept: 'Bewertungen freigeben',
        comment: 'Bewertungen beantworten',
      } },
      notification: { label: 'Benachrichtigungen', text: 'Kunden, die auf wieder lieferbare Artikel warten', privilege: {
        delete: 'Löschen und Aufbewahrung festlegen',
      } },
      customer: { label: 'Kunden', text: 'Kundenkonten mit Adressen und persönlichen Daten', privilege: {
        detail: 'Kundendetails ansehen',
        perform_order: 'Im Namen von Kunden bestellen',
        export: 'Kundenliste exportieren',
      } },
      customerstream: { label: 'Customer Streams', text: 'Gruppen von Kunden nach Regeln, z. B. Stammkunden', privilege: {
        search_index: 'Kundensuche neu aufbauen',
        charts: 'Auswertungen ansehen',
      } },
      order: { label: 'Bestellungen', text: 'Bestellungen, Zahlungs- und Lieferstatus, Belege', privilege: {
        deleteDocument: 'Belege löschen',
        export: 'Bestellliste exportieren',
      } },
      canceledorder: { label: 'Abgebrochene Bestellungen', text: 'Warenkörbe, die nicht zu einer Bestellung wurden', privilege: {
        export: 'Liste der abgebrochenen Bestellungen exportieren',
      } },
      datev: { label: 'DATEV-Export', text: 'Buchungsdaten für die Steuerberatung', privilege: {
        settings: 'Einstellungen ändern',
        preview: 'Vorschau ansehen',
        export: 'Exportieren',
        finalize: 'Endgültig exportieren',
        unlock: 'Endgültige Exporte aufheben',
      } },
      mediamanager: { label: 'Medien', text: 'Bilder und andere Dateien des Shops' },
      emotion: { label: 'Einkaufswelten', text: 'Gestaltete Seiten mit Bildern, Texten und Artikeln' },
      site: { label: 'Shopseiten', text: 'Textseiten wie Impressum, AGB und Datenschutz', privilege: {
        createGroup: 'Gruppen anlegen',
        createSite: 'Seiten anlegen',
        updateSite: 'Seiten ändern',
        deleteSite: 'Seiten löschen',
        deleteGroup: 'Gruppen löschen',
      } },
      blog: { label: 'Blog', text: 'Blogartikel und ihre Kommentare', privilege: {
        comments: 'Kommentare lesen, freigeben und löschen',
      } },
      form: { label: 'Formulare', text: 'Formulare wie Kontakt oder Rückgabe', privilege: {
        createupdate: 'Anlegen und ändern',
      } },
      contenttypemanager: { label: 'Inhaltstypen', text: 'Eigene Arten von Inhalten mit eigenen Feldern' },
      mail: { label: 'E-Mail-Vorlagen', text: 'Texte der E-Mails, die der Shop verschickt' },
      snippet: { label: 'Textbausteine', text: 'Alle kurzen Texte im Shop und ihre Übersetzungen' },
      banner: { label: 'Banner', text: 'Werbebilder in Kategorien' },
      voucher: { label: 'Rabattaktionen und Gutscheine', text: 'Rabattaktionen, Gutscheine und ihre Codes', privilege: {
        export: 'Codes exportieren',
        generate: 'Codes erzeugen',
      } },
      premium: { label: 'Prämienartikel', text: 'Geschenke ab einem Bestellwert' },
      newslettermanager: { label: 'Newsletter', text: 'Newsletter und ihre Empfänger' },
      partner: { label: 'Partnerprogramm', text: 'Partner, die Kunden vermitteln, und ihre Provisionen', privilege: {
        statistic: 'Statistik ansehen',
      } },
      productfeed: { label: 'Produktexporte', text: 'Artikellisten für Preisvergleiche und Marktplätze', privilege: {
        generate: 'Exporte erzeugen',
        sqli: 'Eigene SQL-Bedingungen eintragen',
      } },
      overview: { label: 'Umsatzübersicht', text: 'Umsätze und Bestellungen nach Tagen' },
      analytics: { label: 'Auswertungen', text: 'Statistiken zu Umsatz, Artikeln und Besuchern' },
      widgets: { label: 'Kacheln der Startseite', text: 'Kurzübersichten nach dem Anmelden', privilege: {
        'swag-visitors-customers-widget': 'Besucher und Kunden',
        'swag-last-orders-widget': 'Letzte Bestellungen',
        'swag-sales-widget': 'Umsatz',
        'swag-merchant-widget': 'Händler-Freischaltung',
        'swag-upload-widget': 'Dateien hochladen',
        'swag-notice-widget': 'Notizzettel',
      } },
      benchmark: { label: 'Vergleichszahlen', text: 'Kennzahlen des Shops im Vergleich', privilege: {
        submit: 'Zahlen senden',
        manage: 'Verwalten',
      } },
      config: { label: 'Grundeinstellungen', text: 'Fast alle Einstellungen des Shops, z. B. Shops, Steuern, Länder' },
      payment: { label: 'Zahlungsarten', text: 'Zahlungsarten und wo sie angeboten werden' },
      shipping: { label: 'Versandkosten', text: 'Versandarten und ihre Kosten', privilege: {
        sql_rule: 'Eigene SQL-Regeln eintragen',
      } },
      riskmanagement: { label: 'Riskmanagement', text: 'Regeln, wann eine Zahlungsart gesperrt wird' },
      theme: { label: 'Theme Manager', text: 'Aussehen des Shops', privilege: {
        preview: 'Vorschau ansehen',
        changeTheme: 'Theme wechseln',
        createTheme: 'Themes anlegen',
        uploadTheme: 'Themes hochladen (Programmcode)',
        configureTheme: 'Theme einstellen',
        configureSystem: 'Technische Einstellungen',
      } },
      attributes: { label: 'Freitextfelder verwalten', text: 'Eigene Zusatzfelder für Artikel, Kunden und mehr anlegen' },
      usermanager: { label: 'Benutzer, Rollen und Rechte', text: 'Wer sich im Backend anmelden kann und was er darf; auch Zugangsschlüssel' },
      pluginmanager: { label: 'Plugin Manager', text: 'Erweiterungen des Shops', privilege: {
        upload: 'Plugins hochladen (Programmcode)',
        download: 'Plugins herunterladen',
        install: 'Plugins installieren und aktivieren',
        notification: 'Hinweise auf Aktualisierungen sehen',
      } },
      webhooks: { label: 'Webhooks', text: 'Meldungen über gespeicherte Änderungen an andere Systeme' },
      performance: { label: 'Cache und Performance', text: 'Zwischenspeicher leeren und Geschwindigkeit einstellen', privilege: {
        clear: 'Cache leeren',
      } },
      log: { label: 'Protokolle', text: 'Wer im Backend was geändert hat, und Fehlermeldungen', privilege: {
        system: 'Fehlerprotokolle des Systems ansehen',
      } },
      maillog: { label: 'E-Mail-Protokoll', text: 'Verschickte E-Mails mit Inhalt und Empfänger', privilege: {
        resend: 'E-Mails erneut senden',
        manage: 'E-Mails löschen und Einstellungen ändern',
      } },
      systeminfo: { label: 'Systeminfo', text: 'Systemprüfung, technische Angaben zu Server und Shop', privilege: {
        update: 'Funde der Systemprüfung als gewollt kennzeichnen',
        security: 'Einzelheiten der Sicherheitsprüfungen sehen',
        heartbeat: 'Zustand der Cronjobs für Überwachungsdienste',
      } },
      swagupdate: { label: 'Aktualisierungen', text: 'Neue Versionen des Shops einspielen', privilege: {
        update: 'Shop aktualisieren',
        skipUpdate: 'Aktualisierung überspringen',
        notification: 'Hinweise auf Aktualisierungen sehen',
      } },
    },
  },
};

const en = {
  rights: {
    group: {
      products: 'Articles and catalogue',
      sales: 'Customers and orders',
      content: 'Contents',
      marketing: 'Marketing',
      analysis: 'Figures and analyses',
      settings: 'Settings of the shop',
      system: 'System and administration',
      other: 'Further areas and plugins',
    },
    /** Rights that mean the same in every area */
    privilege: {
      read: 'See',
      create: 'Create',
      update: 'Change',
      edit: 'Change',
      save: 'Create and change',
      write: 'Create and change',
      delete: 'Delete',
      upload: 'Upload',
      export: 'Export',
      import: 'Import',
    },
    area: {
      article: { label: 'Articles', text: 'Edit articles with prices, stock, pictures and variants' },
      articlelist: { label: 'Article overview', text: 'List of all articles with saved filters, quick and mass editing', privilege: {
        createFilters: 'Create filters',
        editFilters: 'Change filters',
        deleteFilters: 'Delete filters',
        editSingleArticle: 'Change single articles in the list',
        doMultiEdit: 'Change many articles at once',
        doBackup: 'Undo mass changes',
        import: 'Import articles',
        export: 'Export articles',
      } },
      category: { label: 'Categories', text: 'Structure and contents of the categories in the shop' },
      supplier: { label: 'Manufacturers', text: 'Manufacturers with logo, description and required details' },
      property: { label: 'Properties', text: 'Properties of articles that customers can filter by' },
      productstream: { label: 'Product streams', text: 'Groups of articles, filled by rules or by hand' },
      vote: { label: 'Article reviews', text: 'Check, approve and answer reviews of customers', privilege: {
        accept: 'Approve reviews',
        comment: 'Answer reviews',
      } },
      notification: { label: 'Notifications', text: 'Customers waiting for articles to be available again', privilege: {
        delete: 'Delete and set how long to keep',
      } },
      customer: { label: 'Customers', text: 'Customer accounts with addresses and personal data', privilege: {
        detail: 'See customer details',
        perform_order: 'Order on behalf of customers',
        export: 'Export the list of customers',
      } },
      customerstream: { label: 'Customer streams', text: 'Groups of customers by rules, e.g. regular customers', privilege: {
        search_index: 'Rebuild the customer search',
        charts: 'See analyses',
      } },
      order: { label: 'Orders', text: 'Orders, payment and delivery status, documents', privilege: {
        deleteDocument: 'Delete documents',
        export: 'Export the list of orders',
      } },
      canceledorder: { label: 'Cancelled orders', text: 'Shopping carts that did not become an order', privilege: {
        export: 'Export the list of cancelled orders',
      } },
      datev: { label: 'DATEV export', text: 'Booking data for the tax adviser', privilege: {
        settings: 'Change settings',
        preview: 'See the preview',
        export: 'Export',
        finalize: 'Export finally',
        unlock: 'Reverse final exports',
      } },
      mediamanager: { label: 'Media', text: 'Pictures and other files of the shop' },
      emotion: { label: 'Shopping worlds', text: 'Designed pages with pictures, texts and articles' },
      site: { label: 'Shop pages', text: 'Text pages such as imprint, terms and privacy', privilege: {
        createGroup: 'Create groups',
        createSite: 'Create pages',
        updateSite: 'Change pages',
        deleteSite: 'Delete pages',
        deleteGroup: 'Delete groups',
      } },
      blog: { label: 'Blog', text: 'Blog articles and their comments', privilege: {
        comments: 'Read, approve and delete comments',
      } },
      form: { label: 'Forms', text: 'Forms such as contact or returns', privilege: {
        createupdate: 'Create and change',
      } },
      contenttypemanager: { label: 'Content types', text: 'Own kinds of contents with own fields' },
      mail: { label: 'E-mail templates', text: 'Texts of the e-mails the shop sends' },
      snippet: { label: 'Snippets', text: 'All short texts in the shop and their translations' },
      banner: { label: 'Banners', text: 'Advertising pictures in categories' },
      voucher: { label: 'Discount promotions and gift vouchers', text: 'Discount promotions, gift vouchers and their codes', privilege: {
        export: 'Export codes',
        generate: 'Generate codes',
      } },
      premium: { label: 'Premium articles', text: 'Gifts from a certain order value' },
      newslettermanager: { label: 'Newsletter', text: 'Newsletters and their recipients' },
      partner: { label: 'Partner programme', text: 'Partners who bring customers, and their commissions', privilege: {
        statistic: 'See statistics',
      } },
      productfeed: { label: 'Product exports', text: 'Article lists for price comparison and marketplaces', privilege: {
        generate: 'Generate exports',
        sqli: 'Enter own SQL conditions',
      } },
      overview: { label: 'Sales overview', text: 'Sales and orders by day' },
      analytics: { label: 'Analytics', text: 'Statistics on sales, articles and visitors' },
      widgets: { label: 'Tiles of the start page', text: 'Short overviews after signing in', privilege: {
        'swag-visitors-customers-widget': 'Visitors and customers',
        'swag-last-orders-widget': 'Latest orders',
        'swag-sales-widget': 'Sales',
        'swag-merchant-widget': 'Approval of merchants',
        'swag-upload-widget': 'Upload files',
        'swag-notice-widget': 'Notes',
      } },
      benchmark: { label: 'Benchmarks', text: 'Key figures of the shop in comparison', privilege: {
        submit: 'Send figures',
        manage: 'Manage',
      } },
      config: { label: 'Basic settings', text: 'Nearly all settings of the shop, e.g. shops, taxes, countries' },
      payment: { label: 'Payment methods', text: 'Payment methods and where they are offered' },
      shipping: { label: 'Shipping costs', text: 'Shipping methods and their costs', privilege: {
        sql_rule: 'Enter own SQL rules',
      } },
      riskmanagement: { label: 'Risk management', text: 'Rules when a payment method is blocked' },
      theme: { label: 'Theme manager', text: 'Appearance of the shop', privilege: {
        preview: 'See the preview',
        changeTheme: 'Change the theme',
        createTheme: 'Create themes',
        uploadTheme: 'Upload themes (program code)',
        configureTheme: 'Configure the theme',
        configureSystem: 'Technical settings',
      } },
      attributes: { label: 'Manage free text fields', text: 'Create own additional fields for articles, customers and more' },
      usermanager: { label: 'Users, roles and rights', text: 'Who can sign in to the backend and what they may do; also access tokens' },
      pluginmanager: { label: 'Plugin manager', text: 'Extensions of the shop', privilege: {
        upload: 'Upload plugins (program code)',
        download: 'Download plugins',
        install: 'Install and activate plugins',
        notification: 'See notices of updates',
      } },
      webhooks: { label: 'Webhooks', text: 'Messages about saved changes to other systems' },
      performance: { label: 'Cache and performance', text: 'Clear the cache and tune the speed', privilege: {
        clear: 'Clear the cache',
      } },
      log: { label: 'Logs', text: 'Who changed what in the backend, and error messages', privilege: {
        system: 'See the error logs of the system',
      } },
      maillog: { label: 'E-mail log', text: 'Sent e-mails with contents and recipients', privilege: {
        resend: 'Send e-mails again',
        manage: 'Delete e-mails and change the settings',
      } },
      systeminfo: { label: 'System info', text: 'System check, technical details of server and shop', privilege: {
        update: 'Mark findings of the system check as intended',
        security: 'See details of the security checks',
        heartbeat: 'State of the cron jobs for monitoring services',
      } },
      swagupdate: { label: 'Updates', text: 'Install new versions of the shop', privilege: {
        update: 'Update the shop',
        skipUpdate: 'Skip an update',
        notification: 'See notices of updates',
      } },
    },
  },
};

export default { de, en };
