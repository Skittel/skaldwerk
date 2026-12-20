<?= view('editor/kopf', ['seite' => 'zugaenge']) ?>
<?php // Eigene Seite für API-Zugänge (UI-Auftrag Phase 5, §44); Neugestaltung folgt in Phase 6 ?>
<main class="ki">
  <h2>API-Zugänge</h2>
  <?= view('editor/_zugaenge', $zugaenge) ?>
  <p class="mut" style="margin-top:1.5rem"><a class="sw-pfeil-link" href="/vorschauen">← Zurück zur Kundenvorschau</a></p>
</main>
</body>
</html>
