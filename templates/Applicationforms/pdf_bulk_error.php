<?php
/**
 * Page affichée dans l'onglet PDF lorsque l'export groupé est refusé.
 *
 * @var \App\View\AppView $this
 * @var string $errorMessage
 */
?>

<main class="container py-4">
    <div class="alert alert-danger" role="alert">
        <h1 class="h4"><?= __('Export PDF impossible') ?></h1>
        <p class="mb-2"><?= h($errorMessage) ?></p>
        <p class="mb-0"><?= __('Aucun PDF n’a été produit.') ?></p>
    </div>
</main>
