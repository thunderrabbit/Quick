<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Quick Admin</title>
    <link rel="stylesheet" href="/css/styles.css">
</head>
<body>
    <div class="PageWrapper">
        <div class="PagePanel">
            <h1>Quick Admin</h1>
            <p>Agents are the LLMs that may place drafts in the
               <a href="/queue/">Quick Queue</a>. They are Quick's own: an agent's
               number here has nothing to do with its actor id on mg.</p>

            <?php if ($error !== ''): ?>
                <p style="color: #dc3545;"><strong><?php echo htmlspecialchars($error, ENT_QUOTES); ?></strong></p>
            <?php endif; ?>
            <?php if ($message !== ''): ?>
                <p style="color: #28a745;"><strong><?php echo htmlspecialchars($message, ENT_QUOTES); ?></strong></p>
            <?php endif; ?>

            <?php if ($new_token !== ''): ?>
                <div class="PageRow">
                    <p>New token for agent <?php echo (int) $new_token_agent_id; ?>.
                       Give it to that agent through a private channel. It goes in the
                       <code>X-Quick-Queue-Token</code> header of a POST to
                       <code>/api/queue/</code>.</p>
                    <input type="text" readonly size="70" onfocus="this.select()"
                           value="<?php echo htmlspecialchars($new_token, ENT_QUOTES); ?>" />
                </div>
            <?php endif; ?>

            <h2>Agents</h2>
            <?php if (empty($agents)): ?>
                <p><em>No agents yet. Add one below.</em></p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr><th>quick_agent_id</th><th>Name</th><th>Added</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($agents as $agent): ?>
                            <tr>
                                <td><?php echo (int) $agent['quick_agent_id']; ?></td>
                                <td><?php echo htmlspecialchars((string) $agent['name'], ENT_QUOTES); ?></td>
                                <td><?php echo htmlspecialchars((string) $agent['created_at'], ENT_QUOTES); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <form action="/admin/" method="POST">
                <?= $csrf->field() ?>
                <input type="hidden" name="action" value="create_agent">
                <label for="agent_name">New agent's name:</label>
                <input type="text" name="name" id="agent_name" maxlength="64" required />
                <input type="submit" value="Add agent" class="greyishBtn">
            </form>

            <h2>API tokens</h2>
            <p>A token can only queue a draft. Quick keeps its SHA-256, so a token is
               shown once, when it is made. An agent may hold
               <?php echo (int) $max_live_tokens; ?> live tokens, so a new one can be
               handed over before the old one is revoked.</p>

            <?php if (!empty($agents)): ?>
                <form action="/admin/" method="POST">
                    <?= $csrf->field() ?>
                    <input type="hidden" name="action" value="generate_token">
                    <label for="token_agent">Agent:</label>
                    <select name="quick_agent_id" id="token_agent">
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?php echo (int) $agent['quick_agent_id']; ?>">
                                <?php echo htmlspecialchars((string) $agent['name'], ENT_QUOTES); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <label for="token_label">Label (optional):</label>
                    <input type="text" name="label" id="token_label" maxlength="255" />
                    <input type="submit" value="Make token" class="greyishBtn">
                </form>
            <?php endif; ?>

            <?php if (empty($tokens)): ?>
                <p><em>No live tokens.</em></p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr><th>Agent</th><th>Label</th><th>Made</th><th>Last used</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tokens as $token): ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string) $token['agent_name'], ENT_QUOTES); ?></td>
                                <td><?php echo htmlspecialchars((string) $token['label'], ENT_QUOTES); ?></td>
                                <td><?php echo htmlspecialchars((string) $token['created_at'], ENT_QUOTES); ?></td>
                                <td><?php echo htmlspecialchars((string) ($token['last_used_at'] ?? 'never'), ENT_QUOTES); ?></td>
                                <td>
                                    <form action="/admin/" method="POST" style="display:inline">
                                        <?= $csrf->field() ?>
                                        <input type="hidden" name="action" value="revoke_token">
                                        <input type="hidden" name="quick_token_id" value="<?php echo (int) $token['quick_token_id']; ?>">
                                        <input type="submit" value="Revoke" class="greyishBtn">
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <p><a href="/admin/migrations.php">Migrations</a> — <a href="/queue/">Quick Queue</a> — <a href="https://quick.robnugen.com">Quick home</a> — <a href="https://mg.robnugen.com/issues/create.php?project_id=21">Add an issue</a></p>
        </div>
    </div>
</body>
</html>
