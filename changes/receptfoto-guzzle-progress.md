---
bump: patch
---

Receptfoto's werden nooit opgehaald omdat Guzzle 8 de groottelimiet via een curl-optie weigerde. De limiet gebruikt nu Guzzle's eigen `progress`-optie; een onverwachte fout laat direct de melding zien bij het recept (`image.error`), en de recepten die eerder faalden worden na de update automatisch opnieuw geprobeerd.
