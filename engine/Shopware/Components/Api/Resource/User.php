<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Api\Resource;

use Doctrine\ORM\Query;
use Nuevo5\Components\Acl\BackendAccess;
use Nuevo5\Components\Acl\LastAdministratorException;
use Nuevo5\Components\Acl\RoleRights;
use Nuevo5\Components\Model\FieldNames;
use Nuevo5\Components\ResultLimit;
use Shopware\Components\Api\Exception as ApiException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ParameterMissingException;
use Shopware\Components\Auth\Validator\UserValidator;
use Shopware\Components\Model\ModelRepository;
use Shopware\Components\Password\Manager;
use Shopware\Models\Config\Element;
use Shopware\Models\Shop\Locale;
use Shopware\Models\User\Repository as UserRepository;
use Shopware\Models\User\Role;
use Shopware\Models\User\User as UserModel;
use Zend_Acl_Resource_Interface;

/**
 * User API Resource
 */
class User extends Resource
{
    /**
     * Not part of an answer, whatever rights the caller has
     */
    private const SECRET_FIELDS = ['apiKey', 'sessionId', 'password', 'encoder'];

    /**
     * @return UserRepository
     */
    public function getRepository()
    {
        return $this->getManager()->getRepository(UserModel::class);
    }

    /**
     * @return ModelRepository<Role>
     */
    public function getRoleRepository()
    {
        return $this->getManager()->getRepository(Role::class);
    }

    /**
     * @param int $id
     *
     * @throws ParameterMissingException
     * @throws NotFoundException
     *
     * @return array|UserModel
     */
    public function getOne($id)
    {
        $this->checkPrivilege('read', 'usermanager');

        if (empty($id)) {
            throw new ParameterMissingException('id');
        }

        $builder = $this->getRepository()->createQueryBuilder('user');
        $builder->select(['users', 'attribute'])
            ->from(UserModel::class, 'users')
            ->leftJoin('users.attribute', 'attribute')
            ->where('users.id = ?1')
            ->setParameter(1, $id);

        /** @var UserModel|array|null $user */
        $user = $builder->getQuery()->getOneOrNullResult($this->getResultMode());

        if (!$user) {
            throw new NotFoundException(sprintf('User by id %s not found', $id));
        }

        if (\is_array($user)) {
            return self::withoutSecrets($user);
        }

        // Objects are for PHP code only: the REST API answers with arrays
        if ((!$this->hasPrivilege('create', 'usermanager') && !$this->hasPrivilege('update', 'usermanager'))
            || !$this->hasRightsOfRole((int) $user->getRoleId(), $this->getContainer()->get(BackendAccess::class)->roleRights())) {
            // Without this the next flush() would save the emptied values
            $this->getManager()->detach($user);
            $user->setApiKey('');
            $user->setSessionId('');
            $user->setPassword('');
            $user->setEncoder('');
        }

        return $user;
    }

    /**
     * Returns a list of user objects.
     *
     * @param int $offset
     * @param int $limit
     *
     * @throws ApiException\CustomValidationException if the list is to be filtered or sorted by a secret field
     *
     * @return array
     */
    public function getList($offset = 0, $limit = 25, array $criteria = [], array $orderBy = [])
    {
        $this->checkPrivilege('read', 'usermanager');
        self::denySecretFields($criteria);
        self::denySecretFields($orderBy);

        $builder = $this->getRepository()->createQueryBuilder('user')
            ->join('user.role', 'role')
            ->addSelect(['attribute'])
            ->leftJoin('user.attribute', 'attribute')
            ->addFilter($criteria)
            ->addOrderBy($orderBy)
            ->addTieBreaker('user.id')
            ->setFirstResult((int) $offset)
            ->setMaxResults(ResultLimit::toNullableInt($limit));

        /** @var Query<UserModel|array<string, mixed>> $query */
        $query = $builder->getQuery();
        $query->setHydrationMode($this->getResultMode());

        $paginator = $this->getManager()->createPaginator($query);

        $users = array_map(
            static fn ($user) => \is_array($user) ? self::withoutSecrets($user) : $user,
            iterator_to_array($paginator)
        );

        return [
            'total' => $paginator->count(),
            'data' => $users,
        ];
    }

    /**
     * @return UserModel
     */
    public function create(array $params)
    {
        $this->checkPrivilege('create', 'usermanager');
        $params = FieldNames::canonical(UserModel::class, $params);

        return $this->changeAccess(function (RoleRights $rights) use ($params): UserModel {
            // Create models
            $user = new UserModel();
            $params = $this->prepareAssociatedData($params, $user);
            unset($params['sessionId']);
            $user->fromArray($params);

            /** @var UserValidator $userValidator */
            $userValidator = $this->getContainer()->get('shopware.auth.validator.user_validator');
            $userValidator->validate($user);
            $this->denyUnlessHasRightsOfRole($user, $rights);

            $this->getManager()->persist($user);
            $this->flush();

            return $user;
        });
    }

    /**
     * @param int $id
     *
     * @throws NotFoundException
     * @throws ParameterMissingException
     *
     * @return UserModel
     */
    public function update($id, array $params)
    {
        $this->checkPrivilege('update', 'usermanager');
        $params = FieldNames::canonical(UserModel::class, $params);

        if (empty($id)) {
            throw new ParameterMissingException('id');
        }

        return $this->changeAccess(function (RoleRights $rights) use ($id, $params): UserModel {
            $builder = $this->getManager()->createQueryBuilder();
            $builder->select([
                'user',
                'userAttribute',
                'role',
            ])
                ->from(UserModel::class, 'user')
                ->leftJoin('user.attribute', 'userAttribute')
                ->leftJoin('user.role', 'role')
                ->where('user.id = ?1')
                ->setParameter(1, $id);

            /** @var UserModel|null $user */
            $user = $builder->getQuery()->getOneOrNullResult(self::HYDRATE_OBJECT);

            if (!$user) {
                throw new NotFoundException(sprintf('User by id %s not found', $id));
            }
            $this->denyUnlessHasRightsOfRole($user, $rights);

            $before = self::signInData($user);
            $params = $this->prepareAssociatedData($params, $user);
            unset($params['sessionId']);
            $user->fromArray($params);

            /** @var UserValidator $userValidator */
            $userValidator = $this->getContainer()->get('shopware.auth.validator.user_validator');
            $userValidator->validate($user);
            $this->denyUnlessHasRightsOfRole($user, $rights);

            $this->getManager()->persist($user);
            $this->flush();
            if ($before !== self::signInData($user)) {
                $this->getContainer()->get(BackendAccess::class)->endSessions([(int) $user->getId()]);
            }

            return $user;
        });
    }

    /**
     * @param int $id
     *
     * @throws ParameterMissingException
     * @throws NotFoundException
     *
     * @return UserModel
     */
    public function delete($id)
    {
        $this->checkPrivilege('delete', 'usermanager');

        if (empty($id)) {
            throw new ParameterMissingException('id');
        }

        return $this->changeAccess(function (RoleRights $rights) use ($id): UserModel {
            /** @var UserModel|null $user */
            $user = $this->getRepository()->find($id);

            if (!$user) {
                throw new NotFoundException(sprintf('User by id %s not found', $id));
            }
            $this->denyUnlessHasRightsOfRole($user, $rights);

            $this->getManager()->remove($user);
            $this->flush();

            return $user;
        });
    }

    /**
     * @param string                                  $privilege
     * @param string|Zend_Acl_Resource_Interface|null $resource
     *
     * @throws ApiException\PrivilegeException
     */
    public function checkPrivilege($privilege, $resource = null)
    {
        if (!$this->getRole() || !$this->getAcl()) {
            throw new ApiException\PrivilegeException('Unable to get role or acl');
        }

        if (!$resource) {
            $calledClass = \get_called_class();
            $calledClass = explode('\\', $calledClass);
            $resource = strtolower(end($calledClass));
        }

        if (!$this->getAcl()->has($resource)) {
            throw new ApiException\PrivilegeException(sprintf('No resource "%s" found', $resource));
        }

        $role = $this->getRole();

        if (!$this->getAcl()->isAllowed($role, $resource, $privilege)) {
            throw new ApiException\PrivilegeException(sprintf('Role "%s" is not allowed to "%s" on resource "%s"', \is_string($role) ? $role : $role->getRoleId(), $privilege, \is_string($resource) ? $resource : $resource->getResourceId()));
        }
    }

    /**
     * @param string      $privilege
     * @param string|null $resource
     *
     * @return bool
     */
    public function hasPrivilege($privilege, $resource = null)
    {
        try {
            $this->checkPrivilege($privilege, $resource);
        } catch (ApiException\PrivilegeException $exception) {
            return false;
        }

        return true;
    }

    /**
     * @throws ApiException\CustomValidationException
     *
     * @return array
     */
    protected function prepareAssociatedData(array $data, UserModel $user)
    {
        // Check if a role id or role name is passed and load the role model or set the role parameter to null.
        if (!empty($data['roleId'])) {
            $data['role'] = $this->getManager()->find(Role::class, $data['roleId']);

            if (empty($data['role'])) {
                throw new ApiException\CustomValidationException(sprintf('Role by id %s not found', $data['roleId']));
            }
        } elseif (isset($data['role']) && ($data['role'] >= 0)) {
            $role = $this->getManager()->getRepository(Role::class)->findOneBy(['name' => $data['role']]);

            if (!$role) {
                throw new ApiException\CustomValidationException(sprintf('Role by name %s not found', $data['role']));
            }
            $data['role'] = $role;
        } else {
            unset($data['role']);
        }

        // Check if a locale id or name is passed.
        if (!empty($data['localeId'])) {
            if (!$this->isLocaleId((int) $data['localeId'])) {
                throw new ApiException\CustomValidationException(sprintf('Locale by id %s not found', $data['localeId']));
            }
        } elseif (!empty($data['locale'])) {
            $localeId = $this->getLocaleIdFromLocale($data['locale']);
            if (!$localeId) {
                throw new ApiException\CustomValidationException(sprintf('Locale by name %s not found', $data['locale']));
            }
            $data['localeId'] = $localeId;
        } else {
            unset($data['locale']);
        }

        if (!empty($data['attribute'])) {
            foreach ($data['attribute'] as $key => $value) {
                if (is_numeric($key)) {
                    $data['attribute']['attribute' . $key] = $value;
                    unset($data[$key]);
                }
            }
        }

        if (empty($data['email']) && empty($user->getEmail())) {
            throw new ApiException\CustomValidationException('An e-mail is required');
        }
        if (empty($data['username']) && empty($user->getUsername())) {
            throw new ApiException\CustomValidationException('A username is required');
        }
        if (empty($data['name']) && empty($user->getName())) {
            throw new ApiException\CustomValidationException('A name is required');
        }

        if (!isset($data['localeId']) && !$user->getLocaleId()) {
            $data['localeId'] = 2; // en_GB
        }

        /** @var Manager $passwordEncoderRegistry */
        $passwordEncoderRegistry = $this->getContainer()->get('passwordencoder');
        $defaultEncoderName = $passwordEncoderRegistry->getDefaultPasswordEncoderName();
        $encoder = $passwordEncoderRegistry->getEncoderByName($defaultEncoderName);

        unset($data['encoder']);
        if (!empty($data['password'])) {
            $data['password'] = $encoder->encodePassword($data['password']);
            $data['encoder'] = $encoder->getName();
        } elseif ($user->getPassword()) {
            // Without a new password the stored one stays
            unset($data['password']);
        } else {
            // A new user without password can only use the API key
            $data['password'] = $encoder->encodePassword(bin2hex(random_bytes(32)));
            $data['encoder'] = $encoder->getName();
        }

        return $data;
    }

    /**
     * {@inheritdoc}
     */
    protected function withoutSecretFields(array $data): array
    {
        return self::withoutSecrets($data);
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    private static function withoutSecrets(array $user): array
    {
        return array_diff_key($user, array_flip(self::SECRET_FIELDS));
    }

    /**
     * Lists are filtered and sorted by fields of the answer only.
     *
     * @param array<array-key, mixed> $conditions filter or sorting, see \Shopware\Components\Model\QueryBuilder
     *
     * @throws ApiException\CustomValidationException
     */
    private static function denySecretFields(array $conditions): void
    {
        $secret = array_map(strtolower(...), self::SECRET_FIELDS);
        foreach ($conditions as $key => $condition) {
            $property = \is_array($condition) && isset($condition['property']) ? $condition['property'] : $key;
            $path = explode('.', \is_scalar($property) ? (string) $property : '');
            if (\in_array(strtolower(trim(end($path))), $secret, true)) {
                throw new ApiException\CustomValidationException(sprintf('Users cannot be filtered or sorted by "%s".', end($path)));
            }
        }
    }

    /**
     * Changes of users wait for each other, and an active administrator must remain.
     *
     * @param callable(RoleRights): UserModel $change
     *
     * @throws ApiException\CustomValidationException
     */
    private function changeAccess(callable $change): UserModel
    {
        try {
            return $this->getContainer()->get(BackendAccess::class)->change($change);
        } catch (LastAdministratorException $exception) {
            throw new ApiException\CustomValidationException($exception->getMessage());
        }
    }

    /**
     * Users are only managed by users who have all rights of their role.
     *
     * @throws ApiException\PrivilegeException
     */
    private function denyUnlessHasRightsOfRole(UserModel $user, RoleRights $rights): void
    {
        $role = $user->getRole();
        $roleId = (int) ($role instanceof Role ? $role->getId() : $user->getRoleId());
        if (!$this->hasRightsOfRole($roleId, $rights)) {
            throw new ApiException\PrivilegeException('The role has rights the current user does not have');
        }
    }

    private function hasRightsOfRole(int $roleId, RoleRights $rights): bool
    {
        $acl = $this->getAcl();
        $role = $this->getRole();

        return $acl !== null && ($acl->isAllowed($role) || $rights->isCoveredBy(
            $roleId,
            static fn (string $resource, ?string $privilege): bool => $acl->isAllowed($role, $resource, $privilege)
        ));
    }

    /**
     * A change of these values ends the backend session.
     *
     * @return array{string, string, int, int}
     */
    private static function signInData(UserModel $user): array
    {
        $role = $user->getRole();

        return [
            (string) $user->getUsername(),
            (string) $user->getPassword(),
            (int) $user->getActive(),
            (int) ($role instanceof Role ? $role->getId() : $user->getRoleId()),
        ];
    }

    private function isLocaleId(int $id): bool
    {
        $element = Shopware()->Models()->getRepository(Element::class)->findOneBy(['name' => 'backendLocales']);
        if (!$element instanceof Element) {
            return false;
        }

        $locales = $element->getValue();
        if (!\is_array($locales)) {
            return false;
        }

        return \in_array($id, $locales);
    }

    private function getLocaleIdFromLocale(string $locale): ?int
    {
        $localeObject = Shopware()->Models()->getRepository(Locale::class)->findOneBy(['locale' => $locale]);
        if (!$localeObject instanceof Locale) {
            return null;
        }

        $localeId = (int) $localeObject->getId();
        if (!$this->isLocaleId($localeId)) {
            return null;
        }

        return $localeId;
    }
}
