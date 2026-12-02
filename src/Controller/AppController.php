<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     0.2.9
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */

namespace App\Controller;

use App\Http\HttpStatusCode;
use App\Service\Security\FieldAuthorizationService;
use App\Service\ValidationErrorPresenter;
use Authorization\IdentityInterface;
use Cake\Controller\Controller;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\UnauthorizedException;
use Cake\Http\Response;

/**
 * Application Controller
 *
 * Add your application-wide methods in the class below, your controllers
 * will inherit them.
 *
 * @link https://book.cakephp.org/5/en/controllers.html#the-app-controller
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 * @property \Authorization\Controller\Component\AuthorizationComponent $Authorization
 */
class AppController extends Controller
{
    /**
     * Affiche un message Flash par champ invalide, ou un échec sans détail ORM.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entité dont la sauvegarde a échoué.
     * @param string $resource Nom de la ressource ORM pour les libellés des champs.
     * @return void
     */
    protected function flashValidationErrors(EntityInterface $entity, string $resource): void
    {
        if ($entity->getErrors() === []) {
            $this->Flash->error(__('Impossible d’enregistrer les données. Veuillez réessayer.'));

            return;
        }

        $presentation = (new ValidationErrorPresenter())->present($entity, $resource);
        /** @var array<string, array{label: string, reasons: list<string>}> $messagesByField */
        $messagesByField = [];
        foreach ($presentation['errors'] as $error) {
            $field = $error['field'];
            $messagesByField[$field] ??= ['label' => $error['label'], 'reasons' => []];
            if (!in_array($error['reason'], $messagesByField[$field]['reasons'], true)) {
                $messagesByField[$field]['reasons'][] = $error['reason'];
            }
        }

        if ($messagesByField === []) {
            $this->Flash->error(__('Impossible d’enregistrer les données. Veuillez réessayer.'));

            return;
        }

        foreach ($messagesByField as $details) {
            $this->Flash->error(__(
                'Champ « {0} » : {1}',
                $details['label'],
                implode(' ', $details['reasons']),
            ));
        }
    }

    /**
     * Retourne le contrat API de validation, ou un échec technique sans erreur ORM.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entité dont la sauvegarde a échoué.
     * @param string $resource Ressource ORM utilisée pour les libellés.
     * @return \Cake\Http\Response Réponse JSON.
     */
    protected function validationErrorResponse(EntityInterface $entity, string $resource): Response
    {
        if ($entity->getErrors() === []) {
            return $this->response->withType('application/json')->withStatus(HttpStatusCode::HTTP_INTERNAL_SERVER_ERROR)
                ->withStringBody((string)json_encode([
                    'success' => false,
                    'message' => __('Impossible d’enregistrer les données. Veuillez réessayer.'),
                ], JSON_UNESCAPED_UNICODE));
        }

        $presentation = (new ValidationErrorPresenter())->present($entity, $resource);

        return $this->response->withType('application/json')->withStatus(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY)
            ->withStringBody((string)json_encode([
                'success' => false,
                'message' => $presentation['summary'],
                'errors' => $presentation['errors'],
            ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Retourne la matrice ACL des champs pour l'identité HTTP courante.
     *
     * @param string $resource Ressource ORM concernée.
     * @return array<string, string> Droits par champ.
     * @throws \Cake\Http\Exception\UnauthorizedException Si l'identité est absente.
     */
    protected function fieldAuthorizationSchema(string $resource): array
    {
        return (new FieldAuthorizationService())->getFieldSchema($this->currentIdentity(), $resource);
    }

    /**
     * Filtre les données reçues avant toute hydratation ORM.
     *
     * @param string $resource Ressource ORM concernée.
     * @param array<string, mixed>|null $data Données à filtrer, ou données POST par défaut.
     * @return array<string, mixed> Données autorisées par la matrice ACL.
     * @throws \Cake\Http\Exception\UnauthorizedException Si l'identité est absente.
     */
    protected function authorizedRequestData(string $resource, ?array $data = null): array
    {
        $identity = $this->currentIdentity();
        $data ??= $this->request->getData();

        return (new FieldAuthorizationService())->filterAuthorizedRequestData($identity, $resource, $data);
    }

    /**
     * Retourne l'identité authentifiée nécessaire aux opérations protégées.
     *
     * @return \Authorization\IdentityInterface Identité authentifiée.
     * @throws \Cake\Http\Exception\UnauthorizedException Si l'identité est absente.
     */
    private function currentIdentity(): IdentityInterface
    {
        $identity = $this->request->getAttribute('identity');
        if (!$identity instanceof IdentityInterface) {
            throw new UnauthorizedException(__('Authentification requise.'));
        }

        return $identity;
    }

    /**
     * Initialization hook method.
     *
     * Use this method to add common initialization code like loading components.
     *
     * e.g. `$this->loadComponent('FormProtection');`
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadComponent('Flash');
        $this->loadComponent('Authentication.Authentication');
        $this->loadComponent('Authorization.Authorization');

        /*
         * Enable the following component for recommended CakePHP form protection settings.
         * see https://book.cakephp.org/5/en/controllers/components/form-protection.html
         */
        //$this->loadComponent('FormProtection');
    }

    /**
     * Callback avant le rendu de la vue.
     * Injecte les flags globaux (comme le mode Impersonate) pour TOUTES les vues HTML.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);

        // Détection propre et sécurisée via le composant Authentication du contrôleur
        $isImpersonating = false;
        if ($this->components()->has('Authentication')) {
            $isImpersonating = $this->Authentication->isImpersonating();
        }

        // Transmet la variable à absolument toutes les vues PHP
        $this->set('isImpersonating', $isImpersonating);
    }

    /**
     * Génère un formateur de droits (grid_rights) standardisé pour le TabulatorAdapter.
     * Automatise le CRUD de base et permet l'injection de règles spécifiques.
     *
     * @param list<string> $extraActions Liste d'actions métiers supplémentaires (ex: ['impersonate', 'validate'])
     * @param callable|null $columnsFormatter Hook pour formater la visibilité spécifique des colonnes
     * @return callable
     */
    protected function createGridRightsFormatter(array $extraActions = [], ?callable $columnsFormatter = null): callable
    {
        $authorization = $this->Authorization;

        return function (EntityInterface $entity) use ($authorization, $extraActions, $columnsFormatter) {
            // 1. Le Socle Industriel Commun (CRUD)
            $actions = [
                'view' => $authorization->can($entity, 'view'),
                'edit' => $authorization->can($entity, 'edit'),
                'delete' => $authorization->can($entity, 'delete'),
            ];

            // 2. Extension dynamique des actions métiers spécifiques
            foreach ($extraActions as $action) {
                $actions[$action] = $authorization->can($entity, $action);
            }

            // 3. Traitement optionnel de la visibilité des colonnes
            $columns = $columnsFormatter ? $columnsFormatter($entity, $authorization) : [];

            return [
                'actions' => $actions,
                'columns' => $columns,
            ];
        };
    }

    /**
     * Callback beforeFilter - Exécuté avant chaque action de contrôleur.
     */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        /** @var \Cake\Http\ServerRequest $request */
        $request = $this->getRequest();

        // 🛡️ PASSERELLE DE SÉCURITÉ : Isolation de DebugKit ET de ErrorController
        // Permet l'affichage des erreurs HTTP (ex: 404 levée par ->get())
        // sans faire planter le middleware d'autorisation.
        if ($request->getParam('plugin') === 'DebugKit') {
            if ($this->components()->has('Authorization')) {
                $this->Authorization->skipAuthorization();
            }

            // Garantit que la page d'erreur est toujours rendue, même hors session
            if ($this->components()->has('Authentication')) {
                $this->Authentication->addUnauthenticatedActions([$request->getParam('action') ?? '*']);
            }
        }
    }

    // /**
    //  * Callback beforeFilter - Exécuté avant chaque action de contrôleur.
    //  * * Cette méthode intercepte la requête pour appliquer des règles de gouvernance globale.
    //  * Elle intègre un mécanisme d'isolation pour le plugin de débogage DebugKit afin d'éviter
    //  * des conflits d'autorisation (AuthorizationRequiredException).
    //  *
    //  * @param \Cake\Event\EventInterface $event L'instance de l'événement courant.
    //  * @return void Renvoie une Response pour interrompre le cycle, ou void.
    //  * @throws \RuntimeException Si les composants requis ne sont pas correctement initialisés.
    //  */
    // public function beforeFilter(EventInterface $event)
    // {
    //     parent::beforeFilter($event);

    //     /** * Récupération sémantique et typée de l'objet Request.
    //      * @var \Cake\Http\ServerRequest $request
    //      */
    //     $request = $this->getRequest();

    //     /**
    //      * 🛡️ PASSERELLE DE SÉCURITÉ : Isolation et dérogation pour le plugin DebugKit
    //      * * DebugKit opère via ses propres contrôleurs internes (ex: ToolbarController).
    //      * Sous l'effet du middleware Authorization strict, ces routes déclenchent une exception
    //      * car DebugKit ne possède pas de règles d'autorisation métier (Policies).
    //      */
    //     if ($request->getParam('plugin') === 'DebugKit') {

    //         // On vérifie de manière défensive la présence du composant pour satisfaire PHPStan
    //         if (!isset($this->Authorization)) {
    //             throw new \RuntimeException('Le composant AuthorizationComponent n\'est pas chargé.');
    //         }

    //         /** * Indique impérativement au Middleware de sécurité d'ignorer la vérification
    //          * de conformité des politiques (Policies) pour les requêtes internes de DebugKit.
    //          */
    //         $this->Authorization->skipAuthorization();

    //         /**
    //          * Sécurité additionnelle (Optionnelle) : Si l'infrastructure exige une session
    //          * authentifiée globale, on autorise l'accès anonyme aux ressources de la toolbar.
    //          */
    //         if (isset($this->Authentication)) {
    //             /** @var \Authentication\Controller\Component\AuthenticationComponent $authentication */
    //             $authentication = $this->Authentication;
    //             $authentication->addUnauthenticatedActions(['*']);
    //         }
    //     }
    // }
}
