<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Quick Queue</title>
    <link rel="stylesheet" href="/css/styles.css">
</head>
<body>
    <div class="PageWrapper">
        <div class="PagePanel">
            <h1>Quick Queue</h1>
            <p>Draft entries placed here by LLMs, oldest first. Open one into
               the poster, review it, and Save it yourself — queueing never posts.</p>
            <p><small>“aiu” is the queueing LLM's actor id in mg (mg.robnugen.com);
               Quick stores only the number — look it up in mg (e.g. jikan list_actors).</small></p>

            <?php if (empty($entries)): ?>
                <p><em>The queue is empty.</em></p>
            <?php endif; ?>

            <?php foreach ($entries as $entry): ?>
                <div class="PageRow">
                    <strong><?php echo htmlspecialchars((string) $entry['title'], ENT_QUOTES); ?></strong>
                    <br><small>queued <?php echo htmlspecialchars((string) $entry['created_at'], ENT_QUOTES); ?>
                    by aiu <?php echo (int) $entry['queued_by_aiu']; ?>
                    <?php if (!empty($entry['source_url'])): ?>
                        — <a href="<?php echo htmlspecialchars((string) $entry['source_url'], ENT_QUOTES); ?>">source</a>
                    <?php endif; ?>
                    <?php if (!empty($entry['opened_at'])): ?>
                        — opened <?php echo htmlspecialchars((string) $entry['opened_at'], ENT_QUOTES); ?>, still pending
                    <?php endif; ?>
                    </small>
                    <br><?php echo htmlspecialchars(mb_strimwidth((string) $entry['post_content'], 0, 200, '…'), ENT_QUOTES); ?>

                    <form action="/queue/" method="POST" style="display:inline">
                        <?= $csrf->field() ?>
                        <input type="hidden" name="quick_queue_id" value="<?php echo (int) $entry['quick_queue_id']; ?>">
                        <input type="hidden" name="action" value="open">
                        <input type="submit" value="Open in poster" class="greyishBtn">
                    </form>
                    <form action="/queue/" method="POST" style="display:inline">
                        <?= $csrf->field() ?>
                        <input type="hidden" name="quick_queue_id" value="<?php echo (int) $entry['quick_queue_id']; ?>">
                        <input type="hidden" name="action" value="done">
                        <input type="submit" value="Mark done" class="greyishBtn">
                    </form>
                    <form action="/queue/" method="POST" style="display:inline">
                        <?= $csrf->field() ?>
                        <input type="hidden" name="quick_queue_id" value="<?php echo (int) $entry['quick_queue_id']; ?>">
                        <input type="hidden" name="action" value="discard">
                        <input type="submit" value="Discard" class="greyishBtn">
                    </form>
                </div>
            <?php endforeach; ?>

            <p><a href="https://quick.robnugen.com">Quick home</a></p>
        </div>
    </div>
</body>
</html>
