<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Quick Migrations</title>
    <link rel="stylesheet" href="/css/styles.css">
</head>
<body>
    <div class="PageWrapper">
        <div class="PagePanel">
            <h1>Quick Migrations</h1>
            <p>Schema files in <code>db_schemas/</code> that are not yet recorded as
               in place on this database, in the order to run them.</p>
            <ul>
                <li><strong>Apply</strong> runs the file's SQL, then records it.</li>
                <li><strong>Mark as already applied</strong> records it and runs nothing.
                    Use it for schema that went live by hand before this page existed.</li>
            </ul>
            <p>There is no undo here. Read the file before you apply it.</p>

            <?php if ($error !== ''): ?>
                <p style="color: #dc3545;"><strong><?php echo htmlspecialchars($error, ENT_QUOTES); ?></strong></p>
            <?php endif; ?>
            <?php if ($message !== ''): ?>
                <p style="color: #28a745;"><strong><?php echo htmlspecialchars($message, ENT_QUOTES); ?></strong></p>
            <?php endif; ?>

            <h2>Pending</h2>
            <?php if (empty($pending_migrations)): ?>
                <p><em>Nothing is pending.</em></p>
            <?php endif; ?>

            <?php foreach ($pending_migrations as $migration): ?>
                <div class="PageRow">
                    <code><?php echo htmlspecialchars((string) $migration, ENT_QUOTES); ?></code>
                    <form action="/admin/migrations.php" method="POST" style="display:inline">
                        <?= $csrf->field() ?>
                        <input type="hidden" name="migration" value="<?php echo htmlspecialchars((string) $migration, ENT_QUOTES); ?>">
                        <input type="hidden" name="action" value="apply">
                        <input type="submit" value="Apply" class="greyishBtn">
                    </form>
                    <form action="/admin/migrations.php" method="POST" style="display:inline">
                        <?= $csrf->field() ?>
                        <input type="hidden" name="migration" value="<?php echo htmlspecialchars((string) $migration, ENT_QUOTES); ?>">
                        <input type="hidden" name="action" value="mark">
                        <input type="submit" value="Mark as already applied" class="greyishBtn">
                    </form>
                </div>
            <?php endforeach; ?>

            <p><a href="/admin/">Quick Admin</a> — <a href="https://quick.robnugen.com">Quick home</a></p>
        </div>
    </div>
</body>
</html>
