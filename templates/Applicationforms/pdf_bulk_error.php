<?php
/**
 * Page affichée dans l'onglet PDF lorsque l'export groupé est refusé.
 *
 * @var \App\View\AppView $this
 * @var string $errorMessage
 */
?>

<main class="container-fluid min-vh-100 d-flex align-items-center py-5">
    <div class="row justify-content-center w-100 mx-0">
        <div class="col-12 col-xl-10 col-xxl-8">
            <section class="alert alert-danger border-2 shadow-lg p-4 p-md-5 mb-0" role="alert" aria-labelledby="pdf-bulk-error-title">
                <div class="d-flex flex-column flex-md-row align-items-start gap-4">
                    <i class="fa-solid fa-triangle-exclamation display-1 flex-shrink-0" aria-hidden="true"></i>
                    <div>
                        <h1 class="display-5 fw-bold mb-3" id="pdf-bulk-error-title"><?= __('Export PDF impossible') ?></h1>
                        <p class="fs-3 fw-semibold mb-3"><?= h($errorMessage) ?></p>
                        <hr>
                        <p class="fs-5 mb-0"><?= __('Aucun PDF n’a été produit.') ?></p>
                    </div>
                </div>
            </section>
        </div>
    </div>
</main>
