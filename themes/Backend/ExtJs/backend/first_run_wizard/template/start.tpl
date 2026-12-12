{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-12; see CHANGELOG.md and the Git history for details. *}
{namespace name='backend/first_run_wizard/main'}

{block name='first_run_wizard_paypal_start'}
<!doctype html>
<html lang="{s name='pay_pal/start/lang'}{/s}">
<head>
    <title>{s name='pay_pal/start/paypal'}{/s} - {s name='pay_pal/start/headline'}{/s}</title>
    <meta charset="utf-8">
    <style>
        body {
            padding: 0;
            margin: 0;
            font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
            font-size: .75rem;
        }

        .wrapper {
            box-sizing: border-box;
            background: #fff;
            padding: 1em;
            border: 1px solid #8ca0c1;
        }

        .headline {
            font-style: italic;
            margin-top: 0;
        }

        .logo {
            margin-bottom: 1em;
        }

        .paragraph {
            margin-bottom: 1em;
        }

        table {
            font-size: 1em;
        }

        table td::before {
            font-weight: bold;
            font-size: 1.5em;
            line-height: .5em;
            margin-right: .1em;
            content: '✔';
        }

        table td:last-child {
            padding-left: 1em;
        }

        .footnote {
            margin: 0;
            font-size: .66em;
        }

        .super {
            vertical-align: super;
            font-size: .75em;
        }

        footer {
            margin-top: 3em;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <p class="headline">{s name='pay_pal/start/headline'}{/s}</p>
        {* nuevo5: the PayPal logo (trademark of PayPal) is replaced by the name as text *}
        <p class="logo"><strong>{s name='pay_pal/start/paypal'}{/s}</strong></p>
        <p class="paragraph">
            {s name='pay_pal/start/main_paragraph'}{/s}
        </p>
        <p class="paragraph">
            {s name='pay_pal/start/sub_paragraph'}{/s}
        </p>
        <table>
            <tr>
                <td>{s name='pay_pal/start/paypal'}{/s}</td>
                <td>{s name='pay_pal/start/credit_card'}{/s}</td>
            </tr>
            <tr>
                <td>{s name='pay_pal/start/direct_debit'}{/s}</td>
                <td>{s name='pay_pal/start/pay_upon_invoice'}{/s}</td>
            </tr>
        </table>
        <footer>
            <p class="footnote">{s name='pay_pal/start/footnote_ecc_study'}{/s}</p>
            <p class="footnote">{s name='pay_pal/start/footnote_risk_assessment'}{/s}</p>
        </footer>
    </div>
</body>
</html>
{/block}
