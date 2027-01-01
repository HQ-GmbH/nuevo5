# Versandarten

## CHANGELOG: Hinzugefügt
- **Warnung bei fest gewähltem Steuersatz der Versandkosten** (2027-01-01; `engine/Nuevo5/AdminApi/SystemCheck/Check/ShopDataChecks.php`, `admin-app/src/features/shipping-methods/`, `admin-app/src/features/system-check/`): Ein fester Steuersatz gilt auch bei Artikeln mit anderen Steuersätzen. Die Versandart und die Systemprüfung weisen darauf hin, dass das möglicherweise nicht dem deutschen Steuerrecht entspricht.
  *Shipping methods: warning if the tax rate of the shipping costs is fixed.*
