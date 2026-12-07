---
bump: minor
---

MCP-koppeling met Claude: het dashboard is een remote MCP-server op `/mcp`, die je in claude.ai als custom connector toevoegt. Claude kan projecten, taken en ideeën lezen, en taken toevoegen of afvinken, projectstatus, voortgang en beschrijving bijwerken en ideeën vastleggen. Verwijderen of archiveren kan het niet; taken uit GitHub blijven alleen-lezen. Koppelen gaat via OAuth: je logt in met 2FA en geeft toestemming op het nieuwe scherm "Claude koppelen". Elke wijziging komt in het auditlog. Een wachtwoordwijziging of de noodrem trekt de koppeling in.
