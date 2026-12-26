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
 * since 2026-12-18; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\ORM\AbstractQuery;
use Shopware\Bundle\CartBundle\CartKey;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\OrderNumberValidator\Exception\InvalidOrderNumberException;
use Shopware\Components\OrderNumberValidator\OrderNumberValidatorInterface;
use Shopware\Components\Privacy\IpAnonymizerInterface;
use Shopware\Components\Random;
use Shopware\Components\Validator\EmailValidator;
use Shopware\Components\Validator\NoUrlValidator;
use Shopware\Models\Form\Form;

/**
 * Shopware Frontend Controller for the form module
 */
class Shopware_Controllers_Frontend_Forms extends Enlight_Controller_Action
{
    /**
     * Contains the validated post data
     *
     * @var array
     */
    public $_postData;

    /**
     * Contains the errors
     *
     * @var array
     */
    public $_errors;

    /**
     * Contains the form elements
     *
     * @var array
     */
    protected $_elements;

    /**
     * Render form - onSubmit checkFields -
     *
     * @throws Exception
     * @throws DomainException
     * @throws Enlight_Exception
     * @throws Zend_Mail_Exception
     * @throws Enlight_Event_Exception
     *
     * @return void
     */
    public function indexAction()
    {
        $id = $this->Request()->getParam('sFid') ?: $this->Request()->getParam('id');
        $id = (int) $id;

        $view = $this->View();
        $view->assign('forceMail', (int) $this->Request()->getParam('forceMail'));
        $view->assign('id', $id);
        $view->assign('sSupport', $this->getContent($id));
        $view->assign('rand', Random::getAlphanumericString(32));

        $success = (bool) $this->Request()->getParam('success');
        if ($success) {
            $view->assign('sSupport', array_merge($view->getAssign('sSupport'), ['sElements' => []]));
        }

        $this->renderElementNote($view);

        $view->assign('success', $success);

        if ($this->Request()->isPost()) {
            $this->handleFormPost($id);
        }
    }

    /**
     * @throws Enlight_Exception
     * @throws Zend_Mail_Exception
     * @throws Enlight_Event_Exception
     *
     * @deprecated in 5.6, will be protected in 5.8
     *
     * Commit form via email (default) or database (ticket system)
     * Method is extended in SwagTicketSystem
     *
     * @return void
     */
    public function commitForm()
    {
        $mail = $this->get('mail');

        // Email field available check
        foreach ($this->_elements as $element) {
            if ($element['typ'] === 'email') {
                $postEmail = trim($this->_postData[$element['id']]);
            }
        }

        if (!empty($postEmail)) {
            $mail->setReplyTo($postEmail);
        }

        $content = $this->View()->getAssign('sSupport');

        $mailBody = $this->replaceVariables($content['email_template']);
        $mailSubject = $this->replaceVariables($content['email_subject']);

        $receivers = explode(',', $content['email']);
        $receivers = array_map('trim', $receivers);

        $mail->setFrom(Shopware()->Config()->get('Mail'));
        $mail->clearRecipients();
        $mail->addTo($receivers);
        $mail->setBodyText($mailBody);
        $mail->setSubject($mailSubject);

        $mail = Shopware()->Events()->filter('Shopware_Controllers_Frontend_Forms_commitForm_Mail', $mail, ['subject' => $this]);

        if (!$mail->send()) {
            throw new Enlight_Exception('Could not send mail');
        }
    }

    /**
     * @param int $formId
     *
     * @throws Enlight_Exception
     * @throws Exception
     *
     * @return array
     */
    protected function getContent($formId)
    {
        $fields = [];
        $labels = [];

        $shopId = $this->container->get(ContextServiceInterface::class)->getShopContext()->getShop()->getId();

        $modelManager = $this->getModelManager();
        $query = $modelManager->getRepository(Form::class)->getActiveFormQuery($formId, $shopId);

        $form = $query->getOneOrNullResult(AbstractQuery::HYDRATE_OBJECT);

        if (!$form instanceof Form) {
            throw new Enlight_Controller_Exception(
                'Form not found',
                Enlight_Controller_Exception::Controller_Dispatcher_Controller_Not_Found
            );
        }

        $attributeArray = [];
        if ($form->getAttribute() !== null) {
            $attributeArray = $modelManager->toArray($form->getAttribute());
            $modelManager->detach($form->getAttribute());
        }

        $modelManager->detach($form);
        foreach ($form->getFields() as $field) {
            $modelManager->detach($field);
        }

        foreach ($form->getFields() as $field) {
            $fieldId = $field->getId();
            $this->_elements[$fieldId] = [
                'id' => (string) $fieldId, // intended string cast to keep compatibility
                'name' => $field->getName(),
                'note' => $field->getNote(),
                'typ' => $field->getTyp(),
                'required' => (string) $field->getRequired(),  // intended string cast to keep compatibility
                'label' => $field->getLabel(),
                'class' => $field->getClass(),
                'value' => $field->getValue(),
                'error_msg' => $field->getErrorMsg(),
            ];
        }

        $this->translateForm($form, $this->_elements);

        if ($this->Request()->isPost()) {
            $this->checkFields();
        }

        $orderNumber = $this->Request()->getParam('sOrdernumber');

        if (!$this->Request()->isPost() || empty($this->Request()->Submit) || !empty($this->_errors)) {
            foreach ($this->_elements as $id => $element) {
                if ($element['name'] === 'sordernumber') {
                    try {
                        $this->get(OrderNumberValidatorInterface::class)->validate($orderNumber);

                        $product = Shopware()->Modules()->Articles()->sGetArticleNameByOrderNumber($orderNumber);

                        $element['value'] = sprintf('%s (%s)', $product, $this->get('shopware.escaper')->escapeHtml($orderNumber));
                        $this->_elements[$id]['value'] = $element['value'];
                    } catch (InvalidOrderNumberException $exception) {
                        // Explicit empty catch
                    } catch (TypeError $exception) {
                        // Explicit empty catch
                    }
                }

                if ($element['name'] === 'inquiry' && !empty($this->Request()->sInquiry)) {
                    switch ($this->Request()->sInquiry) {
                        case 'basket':
                            $text = Shopware()->Snippets()->getNamespace('frontend/detail/comment')->get('InquiryTextBasket');
                            $getBasket = Shopware()->Modules()->Basket()->sGetBasket();
                            foreach ($getBasket[CartKey::POSITIONS] ?? [] as $basketRow) {
                                if (empty($basketRow['modus'])) {
                                    $text .= sprintf(
                                        "\n%s x %s (%s) - %s %s",
                                        $basketRow['quantity'],
                                        $basketRow['articlename'],
                                        $basketRow['ordernumber'],
                                        $basketRow['price'],
                                        Shopware()->System()->sCurrency['currency']
                                    );
                                }
                            }
                            if (!empty($text)) {
                                $this->_elements[$id]['value'] = $text;
                                $element['value'] = $text;
                            }
                            break;

                        case 'detail':
                            if ($orderNumber !== null) {
                                $getName = Shopware()->Modules()->Articles()->sGetArticleNameByOrderNumber($orderNumber);
                                $text = Shopware()->Snippets()->getNamespace('frontend/detail/comment')->get('InquiryTextArticle');
                                $text .= ' ' . $getName . ' (' . htmlentities($orderNumber, ENT_QUOTES | ENT_HTML5) . ')';
                                $this->_elements[$id]['value'] = $text;
                                $element['value'] = $text;
                            }
                            break;
                    }
                }

                $fields[$id] = $this->_createInputElement($element, $this->_postData[$id]);
                $labels[$id] = $this->_createLabelElement($element);
            }
        }

        // prepare form data for view
        $formData = [
            'id' => (string) $form->getId(),  // intended string cast to keep compatibility
            'active' => $form->getActive(),
            'name' => $form->getName(),
            'text' => $form->getText(),
            'text2' => $form->getText2(),
            'email' => $form->getEmail(),
            'email_template' => $form->getEmailTemplate(),
            'email_subject' => $form->getEmailSubject(),
            'metaTitle' => $form->getMetaTitle(),
            'metaDescription' => $form->getMetaDescription(),
            'metaKeywords' => $form->getMetaKeywords(),
            'attribute' => $attributeArray,
        ];

        return array_merge($formData, [
            'sErrors' => $this->_errors,
            // nuevo5 (R5, WCAG 3.3.1): error text per field, shown at the field (frontend/forms/form-elements.tpl)
            'sFieldErrors' => $this->getFieldErrors(),
            'sElements' => $this->_elements,
            'sFields' => $fields,
            'sLabels' => $labels,
        ]);
    }

    /**
     * Create label element
     *
     * @param array $element
     *
     * @return string
     */
    protected function _createLabelElement($element)
    {
        // nuevo5 (R5): the label of a field with two inputs (text2) belongs to the first input
        $for = $element['typ'] === 'text2' ? explode(';', (string) $element['name'])[0] : $element['name'];
        $output = sprintf('<label for="%s">', htmlspecialchars((string) $for, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false));
        if ($element['typ'] === 'text2') {
            // The semicolon of an encoded character ("Stra&szlig;e") does not separate the parts, the one of "Q&A;" does
            $output .= preg_replace_callback(
                '/&[#\w]+;|;/',
                static fn (array $match): string => html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8') === $match[0] ? str_replace(';', '/', $match[0]) : $match[0],
                (string) $element['label']
            );
        } else {
            $output .= (string) $element['label'];
        }
        if ((bool) $element['required'] === true) {
            $output .= '*';
        }
        $output .= ":</label>\r\n";

        return $output;
    }

    /**
     * Create input element method
     *
     * @param array<string>|string|null $post
     *
     * @return string
     */
    protected function _createInputElement(array $element, $post = null)
    {
        if ((int) $element['required'] === 1) {
            $requiredField = 'is--required required';
            $requiredFieldSnippet = '%*%';
            $requiredFieldAria = 'required="required" aria-required="true"';
        } else {
            $requiredField = '';
            $requiredFieldSnippet = '';
            $requiredFieldAria = '';
        }

        // nuevo5 (R5, WCAG 3.3.2): every field has a visible <label> (frontend/forms/form-elements.tpl), so the
        // label is no longer repeated as placeholder. Fields with an error reference the error text at the field
        // and are marked invalid (WCAG 3.3.1, 4.1.2).
        $errorAria = $this->getErrorAria($element);
        // nuevo5 (R5, WCAG 1.3.1/4.1.2): accessible name for fields whose label is not a placeholder or <label>
        $ariaLabel = sprintf('aria-label="%s"', $this->getAccessibleName((string) $element['label']));

        switch ($element['typ']) {
            case 'password':
            case 'hidden':
            case 'email':
            case 'text':
            case 'textarea':
            case 'alphanumeric':
            case 'file':
            case 'date':
            case 'nourl': // nuevo5: keeps the input like "text" and shows the preset
                if (\is_array($post)) {
                    break;
                }
                $post = $this->_filterInput($post);
                if (empty($post) && !empty($element['value'])) {
                    $post = $element['value'];
                }

                if ($element['typ'] !== 'textarea') {
                    $post = str_replace('"', '', $post);
                }
                break;

            case 'text2':
                if (!\is_array($post)) {
                    break;
                }
                $post[0] = $this->_filterInput($post[0]);
                if (empty($post[0]) && !empty($element['value'][0])) {
                    $post[0] = $element['value'][0];
                }
                $post[0] = str_replace('"', '', $post[0]);

                $post[1] = $this->_filterInput($post[1]);
                if (empty($post[0]) && !empty($element['value'][1])) {
                    $post[1] = $element['value'][1];
                }
                $post[1] = str_replace('"', '', $post[1]);
                break;

            default:
                break;
        }

        $escape = static fn ($value): string => htmlspecialchars(\is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

        $output = '';
        switch ($element['typ']) {
            case 'password':
            case 'hidden':
            case 'email':
            case 'text':
            case 'date': // nuevo5: the date picker of the browser; without this case the shop showed only the label
                $output .= sprintf(
                    "<input type=\"%s\" class=\"%s %s\" %s value=\"%s\" id=\"%s\" %s name=\"%s\"/>\r\n",
                    $element['typ'],
                    $escape($element['class']),
                    $requiredField,
                    $requiredFieldAria,
                    $escape($post),
                    $escape($element['name']),
                    $errorAria,
                    $escape($element['name'])
                );
                break;

            case 'nourl':
                $output .= sprintf(
                    "<input type=\"%s\" class=\"%s %s\" %s value=\"%s\" id=\"%s\" %s name=\"%s\"/>\r\n",
                    'text',
                    $escape($element['class']),
                    $requiredField,
                    $requiredFieldAria,
                    $escape($post),
                    $escape($element['name']),
                    $errorAria,
                    $escape($element['name'])
                );
                break;

            case 'checkbox':
                if ($post == $element['value']) {
                    $checked = ' checked';
                } else {
                    $checked = '';
                }
                $output .= sprintf(
                    "<input type=\"%s\" class=\"%s %s\" %s %s %s value=\"%s\" id=\"%s\" name=\"%s\"%s/>\r\n",
                    $element['typ'],
                    $escape($element['class']),
                    $requiredField,
                    $requiredFieldAria,
                    $ariaLabel,
                    $errorAria,
                    $escape($element['value']),
                    $escape($element['name']),
                    $escape($element['name']),
                    $checked
                );
                break;

            case 'file':
                $output .= sprintf(
                    "<input type=\"%s\" class=\"%s %s file\" %s id=\"%s\" %s name=\"%s\" maxlength=\"100000\" accept=\"%s\"/>\r\n",
                    $element['typ'],
                    $escape($element['class']),
                    $requiredField,
                    $requiredFieldAria,
                    $escape($element['name']),
                    $errorAria,
                    $escape($element['name']),
                    $escape($element['value'])
                );
                break;

            case 'text2':
                $element['class'] = explode(';', $element['class']);
                $element['name'] = explode(';', $element['name']);

                // nuevo5 (R5, WCAG 3.3.2): no placeholders; both inputs get their own name (part of the label before
                // and after ";"). The visible label names both parts and belongs to the first input.
                $placeholders = explode(';', $this->getAccessibleName((string) $element['label'], false));
                $placeholders[1] = $placeholders[1] ?? $placeholders[0];
                $placeholder0 = sprintf(
                    'aria-label="%s" %s',
                    htmlspecialchars(trim($placeholders[0]), ENT_QUOTES),
                    $errorAria
                );
                $placeholder1 = sprintf(
                    'aria-label="%s" %s',
                    htmlspecialchars(trim($placeholders[1]), ENT_QUOTES),
                    $errorAria
                );

                $output .= sprintf(
                    "<input type=\"text\" class=\"%s %s\" %s value=\"%s\" %s id=\"%s\" name=\"%s\"/>\r\n",
                    $escape($element['class'][0]),
                    $requiredField,
                    $requiredFieldAria,
                    $escape($post[0]),
                    $placeholder0,
                    $escape($element['name'][0]),
                    $escape($element['name'][0])
                );
                $output .= sprintf(
                    "<input type=\"text\" class=\"%s %s\" %s value=\"%s\" %s id=\"%s\" name=\"%s\"/>\r\n",
                    $escape($element['class'][1]),
                    $requiredField,
                    $requiredFieldAria,
                    $escape($post[1]),
                    $placeholder1,
                    $escape($element['name'][1]),
                    $escape($element['name'][1])
                );
                break;

            case 'textarea':
                if (empty($post) && $element['value']) {
                    $post = $element['value'];
                }
                $output .= sprintf(
                    "<textarea class=\"%s %s\" %s id=\"%s\" %s name=\"%s\">%s</textarea>\r\n",
                    $escape($element['class']),
                    $requiredField,
                    $requiredFieldAria,
                    $escape($element['name']),
                    $errorAria,
                    $escape($element['name']),
                    $escape($post)
                );
                break;

            case 'select':
                $values = explode(';', $element['value']);
                $output .= sprintf(
                    "<select class=\"%s %s\" %s %s %s id=\"%s\" name=\"%s\">\r\n\t", $escape($element['class']),
                    $requiredField,
                    $requiredFieldAria,
                    $ariaLabel,
                    $errorAria,
                    $escape($element['name']),
                    $escape($element['name'])
                );

                if (!empty($requiredField)) {
                    $requiredField = 'disabled="disabled"';
                }

                // An option shows text only; tags like those of other labels would not be shown, but "<5 kg" is no tag
                $label = $escape(preg_replace('~</?[a-z][^<>]*>~i', '', (string) $element['label'])) . $requiredFieldSnippet;

                if (empty($post)) {
                    $output .= sprintf('<option selected="selected" %s value="">%s</option>', $requiredField, $label);
                } else {
                    $output .= sprintf('<option %s value="">%s</option>', $requiredField, $label);
                }
                foreach ($values as $value) {
                    if ($value == $post) {
                        $output .= sprintf('<option selected>%s</option>', $escape($value));
                    } else {
                        $output .= sprintf('<option>%s</option>', $escape($value));
                    }
                }
                $output .= "</select>\r\n";
                break;

            case 'radio':
                $values = explode(';', $element['value']);
                foreach ($values as $value) {
                    $checked = '';

                    if ($value == $post) {
                        $checked = ' checked';
                    }

                    // nuevo5 (R5): each option inside its <label>, so that it has an accessible name
                    $output .= sprintf(
                        '<label><input type="radio" class="%s %s" value="%s" id="%s" name="%s"%s> %s</label> ',
                        $escape($element['class']),
                        $requiredField,
                        $escape($value),
                        $escape($element['name']),
                        $escape($element['name']),
                        $checked,
                        $escape($value)
                    );
                }
                $output .= "\r\n";
                break;
        }

        return $output;
    }

    /**
     * nuevo5 (Roadmap R5, WCAG 3.3.1): attributes of a field with an error, empty otherwise. The error text is
     * rendered by frontend/forms/form-elements.tpl with the id "support--error-{field id}".
     *
     * @param array<string, mixed> $element
     */
    protected function getErrorAria(array $element): string
    {
        if (!isset($this->_errors['e'][$element['id']])) {
            return '';
        }

        return sprintf('aria-invalid="true" aria-describedby="support--error-%s"', htmlspecialchars((string) $element['id'], ENT_QUOTES));
    }

    /**
     * nuevo5 (Roadmap R5, WCAG 3.3.1 and 3.3.3): error text per field id. Fields with a failed validation get the
     * error message of the field if the shop owner has entered one, all others the general text.
     *
     * @return array<int|string, string>
     */
    protected function getFieldErrors(): array
    {
        $fieldErrors = [];
        $snippets = $this->get('snippets')->getNamespace('frontend/forms/elements');
        $invalid = $this->_errors['v'] ?? [];

        foreach (array_keys($this->_errors['e'] ?? []) as $id) {
            if ($id === 'sCaptcha' || !isset($this->_elements[$id])) {
                continue;
            }
            $message = (string) ($this->_elements[$id]['error_msg'] ?? '');
            if (!\in_array($id, $invalid) || trim($message) === '') {
                $message = (string) $snippets->get('SupportInfoFillField', 'Please fill in this required field.');
            }
            $fieldErrors[$id] = $message;
        }

        return $fieldErrors;
    }

    /**
     * @param string|null $input
     *
     * @return string
     */
    protected function _filterInput($input)
    {
        if (!\is_string($input)) {
            return '';
        }

        // Remove all control characters, unassigned, private use, formatting and surrogate code points
        $input = preg_replace('#[^\PC\s]#u', '', $input);
        if (!\is_string($input)) {
            return '';
        }

        $temp = str_replace('"', '', $input);
        if (preg_match('#{\s*/*literal\s*}#i', $temp) > 0) {
            return '';
        }

        return $this->get('shopware.escaper')->escapeHtml($input);
    }

    /**
     * Validate input method
     *
     * Populates $this->_postData
     *
     * @throws Exception
     *
     * @return array
     */
    protected function _validateInput(array $inputs, array $elements)
    {
        $errors = [];

        $emailValidator = $this->container->get(EmailValidator::class);
        $noUrlValidator = $this->container->get(NoUrlValidator::class);

        // One value per field; a list counts as empty
        $inputs = array_filter($inputs, static fn ($input): bool => !\is_array($input));

        foreach ($elements as $element) {
            $valid = true;
            $value = '';
            if ($element['typ'] === 'text2') {
                $value = [];
                $element['name'] = explode(';', $element['name']);
                if (!empty($inputs[$element['name'][0]])) {
                    $value[0] = $inputs[$element['name'][0]];
                }
                if (!empty($inputs[$element['name'][1]])) {
                    $value[1] = $inputs[$element['name'][1]];
                }
            } elseif (!empty($inputs[$element['name']])) {
                $value = $inputs[$element['name']];
            }

            if (!empty($value)) {
                switch ($element['typ']) {
                    case 'date':
                        // nuevo5: the input is posted by name, not by id
                        $values = \is_string($value) ? preg_split('#\D#', $value, -1, PREG_SPLIT_NO_EMPTY) : false;
                        if (!\is_array($values)) {
                            unset($value);
                            $valid = false;
                            break;
                        }
                        if (\count($values) !== 3) {
                            unset($value);
                            $valid = false;
                            break;
                        }
                        // nuevo5: year first as browsers send it, otherwise day first; mktime() turned impossible dates into others
                        [$year, $month, $day] = array_map(intval(...), \strlen($values[0]) === 4 ? $values : array_reverse($values));
                        if ($year < 1000 || $year > 9999 || !checkdate($month, $day, $year)) {
                            unset($value);
                            $valid = false;
                            break;
                        }
                        $value = sprintf('%04d-%02d-%02d', $year, $month, $day);
                        break;

                    case 'email':
                        $value = strtolower($value);
                        if (!$emailValidator->isValid($value)) {
                            unset($value);
                            $valid = false;
                            break;
                        }
                        $host = trim(substr($value, strpos($value, '@') + 1));
                        if (empty($host) || !gethostbyname($host)) {
                            unset($value);
                            $valid = false;
                        }
                        break;

                    case 'text2':
                        foreach (array_keys($value) as $key) {
                            $value[$key] = trim(strip_tags($value[$key]));
                            if (empty($value[$key])) {
                                unset($value[$key]);
                                $valid = false;
                            }
                            $value = array_values($value);
                        }
                        break;

                    case 'nourl':
                        if (!$noUrlValidator->isValid($value)) {
                            unset($value);
                            $valid = false;
                            break;
                        }
                        break;

                    default:
                        $value = trim(strip_tags($value));
                        if (empty($value)) {
                            unset($value);
                            $valid = true;
                            break;
                        }
                        break;
                }
            }
            if ($valid === false && (bool) $element['required'] === true) {
                $errors['v'][] = $element['id'];
                $errors['e'][$element['id']] = true;
            } elseif (empty($value) && (bool) $element['required'] === true) {
                $errors['e'][$element['id']] = true;
            }
            if (isset($value)) {
                $this->_postData[$element['id']] = $value;
            }
        }

        return $errors;
    }

    /**
     * @return Form
     */
    protected function translateForm(Form $form, array &$fields)
    {
        $context = $this->get(ContextServiceInterface::class)->getContext();

        $translation = $this->get(Shopware_Components_Translation::class)->readWithFallback(
            $context->getShop()->getId(),
            $context->getShop()->getFallbackId(),
            'forms',
            $this->View()->getAssign('id')
        );

        if (!empty($translation)) {
            $form->fromArray($translation);
        }

        if (!empty($form->getAttribute())) {
            $translation = $this->get(Shopware_Components_Translation::class)->readWithFallback(
                $context->getShop()->getId(),
                $context->getShop()->getFallbackId(),
                's_cms_support_attributes',
                $this->View()->getAssign('id')
            );

            if (!empty($translation)) {
                $data = [];

                foreach ($translation as $key => $value) {
                    $newKey = str_replace('__attribute_', '', $key);
                    if (\is_string($newKey)) {
                        $data[$newKey] = $value;
                    }
                }

                $form->getAttribute()->fromArray($data);
            }
        }

        $elementIds = array_keys($fields);

        $fieldTranslations = $this->get(Shopware_Components_Translation::class)->readBatchWithFallback(
            $context->getShop()->getId(),
            $context->getShop()->getFallbackId(),
            'forms_elements',
            $elementIds,
            false
        );

        foreach ($fieldTranslations as $fieldTranslation) {
            $key = $fieldTranslation['objectkey'];
            $translation = $fieldTranslation['objectdata'];

            // If we have another field type selected in the translation and no value is translated, don't use the translation
            if (isset($translation['typ']) && !isset($translation['value']) && $translation['typ'] !== $fields[$key]['typ']) {
                $translation['value'] = '';
            }

            $fields[$key] = $translation + $fields[$key];
        }

        return $form;
    }

    /**
     * nuevo5: label of a field as plain text, for an attribute with the characters of HTML encoded. Labels may contain
     * tags and characters that are encoded already ("Stra&szlig;e"), the visible label shows them the same way.
     */
    private function getAccessibleName(string $label, bool $encode = true): string
    {
        // "<5 kg" is no tag
        $text = trim(html_entity_decode((string) preg_replace('~</?[a-z][^<>]*>~i', '', $label), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $encode ? htmlspecialchars($text, ENT_QUOTES) : $text;
    }

    /**
     * @throws Exception
     */
    private function renderElementNote(Enlight_View_Default $view): void
    {
        $rendererService = $this->container->get('shopware.form.string_renderer_service');

        $elements = [];
        foreach ($view->getAssign('sSupport')['sElements'] as $key => &$element) {
            if (empty($element['note'])) {
                $elements[$key] = $element;
                continue;
            }

            $element['note'] = $rendererService->render($element['note'], $view->getAssign(), $element);
            $elements[$key] = $element;
        }
        unset($element);

        $view->assign('sSupport', array_merge($view->getAssign('sSupport'), ['sElements' => $elements]));
    }

    /**
     * @throws Enlight_Exception
     * @throws Zend_Mail_Exception
     * @throws Enlight_Event_Exception
     */
    private function handleFormPost(int $formId): void
    {
        if (\count($this->_errors) || empty($this->Request()->Submit)) {
            return;
        }

        $this->commitForm();

        $this->redirect(
            [
                'controller' => 'forms',
                'action' => 'index',
                'sFid' => $formId,
                'success' => 1,
            ]
        );
    }

    /**
     * Validate input - check form field rules defined by merchant
     * Checks captcha and doing simple blacklist-/spam-check
     *
     * Populates $this->_errors
     * Modifies  $this->_elements
     *
     * @throws Exception
     */
    private function checkFields(): void
    {
        $this->_errors = $this->_validateInput($this->Request()->getPost(), $this->_elements);

        if (!empty(Shopware()->Config()->get('CaptchaColor'))) {
            $captchaValidator = $this->container->get('shopware.captcha.validator');

            if (!$captchaValidator->validate($this->Request())) {
                $this->_elements['sCaptcha']['class'] = ' instyle_error has--error';
                $this->_errors['e']['sCaptcha'] = true;
            }
        }

        if (!empty($this->_errors)) {
            foreach ($this->_errors['e'] as $key => $value) {
                if (isset($this->_errors['e'][$key])) {
                    if ($this->_elements[$key]['typ'] === 'text2') {
                        $class = explode(';', $this->_elements[$key]['class']);
                        $this->_elements[$key]['class'] = implode(' instyle_error has--error;', $class) . ' instyle_error has--error';
                    } else {
                        $this->_elements[$key]['class'] .= ' instyle_error has--error';
                    }
                }
            }
        }
    }

    /**
     * Replaces placeholder variables
     */
    private function replaceVariables(string $content): string
    {
        foreach ($this->_postData as $key => $value) {
            if ($this->_elements[$key]['typ'] === 'text2') {
                $names = explode(';', $this->_elements[$key]['name']);
                $content = str_replace(
                    ['{sVars.' . $names[0] . '}', '{sVars.' . $names[1] . '}'],
                    [$value[0], $value[1]],
                    $content
                );
            } else {
                $content = str_replace('{sVars.' . $this->_elements[$key]['name'] . '}', $value, $content);
            }
        }

        $ip = $this->get(IpAnonymizerInterface::class)->anonymize($this->Request()->getClientIp());

        $content = str_replace(
            ['{sIP}', '{sDateTime}', '{sShopname}'],
            [$ip, date('d.m.Y h:i:s'), Shopware()->Config()->get('shopName')],
            $content
        );

        return strip_tags($content);
    }
}
