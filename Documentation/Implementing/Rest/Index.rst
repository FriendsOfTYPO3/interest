.. include:: ../../Includes.txt

.. _implementing-rest:

========
REST API
========

..  contents::
    :local:
    :depth: 2

.. _implementing-rest-basic:

Basic request URL
=================

Requests to the REST API usually follow a simple pattern, where all of the
parts, except from the endpoint, are optional or can be supplied elsewhere:

.. code-block:: text

   http://www.example.org/[endpoint]/[table]/[remoteId]/[language]/[workspace]

Example with values added:

.. code-block:: text

   http://www.example.org/rest/tt_content/Content-531/nb-NO/0

.. _implementing-rest-optional-parts:

Optional URL parts
==================

`[language]` and `[workspace]` are fully optional and can be left out entirely:

.. code-block:: text

   http://www.example.org/[endpoint]/[table]/[remoteId]

They can also be supplied in the query string:

.. code-block:: text

   http://www.example.org/[endpoint]/[table]/[remoteId]?language=[language]&workspace=[workspace]

.. _implementing-rest-authentication:

Authentication
==============

..  versionadded:: 3.1
    Requests can be made with `basic` or `bearer`
    authentication. Previously, `basic` authentication was only available when
    retrieving a `bearer` token through the `authenticate` endpoint.

.. _implementing-rest-authentication-security-performance:

Security and performance considerations
---------------------------------------

`basic` authentication is *not as secure* and less performant than bearer
authentication. Because it requires you to encode and transmit your backend
username and password with every request, it offers inferior security.

`bearer` authentication is a token-based system where you first retrieve a
temporary token and then use only this token for subsequent requests.

.. _implementing-rest-authentication-basic:

Scheme: `basic`
---------------

.. _implementing-rest-authentication-basic-generating:

Generating your authentication string
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

The `basic` HTTP authentication schema, uses a Base64-encoded string consisting
of a backend username and the corresponding password, separated by a colon: `:`.

Given the username "testuser" and password "test1234", the concatenated string
will be "testuser:test1234" and the Base64-encoded version:
"dGVzdHVzZXI6dGVzdDEyMzQ=".

You can base64-encode a string by using built-in terminal commands:

..  code-block:: bash

    # Will output: dGVzdHVzZXI6dGVzdDEyMzQ=
    echo -n "testuser:test1234" | base64

..  warning::
    Using online tools for encoding your password is not advisable!

.. _implementing-rest-authentication-basic-using:

Using `basic` authentication in a request
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

Authentication is done using the `Authorization` HTTP header.

.. code-block:: bash

   curl -XPOST \
        -H 'Authorization: basic dGVzdHVzZXI6dGVzdDEyMzQ=' \
        -v 'https://example.org/rest/pages/testPage' \
        -d '{"data":{"title":"Test Name","pid":"siteRootPage"}}'

The request will return a JSON response body:

.. code-block:: json

   {"success":true,"message":"1 operation completed successfully."}

.. _implementing-rest-authentication-basic-apache:

Fixing Apache and the authorization HTTP header
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

When using Apache there is a need to add the following to .htaccess

.. code-block:: bash

   RewriteEngine On
   RewriteCond %{HTTP:Authorization} ^(.*)
   RewriteRule .* - [e=HTTP_AUTHORIZATION:%1]

.. _implementing-rest-authentication-bearer:

Scheme: bearer (OAuth)
----------------------

.. _implementing-rest-authentication-bearer-token:

Retrieving an authentication token
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

When you use the `bearer` HTTP authentication scheme, you must first retrieve
an authentication token through the `authenticate` endpoint
using :ref:`\`basic\` authentication <implementing-rest-authentication-basic>`.

.. code-block:: bash

   curl -XPOST \
        -H 'Authorization: basic dGVzdHVzZXI6dGVzdDEyMzQ=' \
        -v 'https://example.org/rest/authenticate'

.. note::
   `authenticate` is a special endpoint used when retrieving a token. The request
   must use the `POST` method.

This request will return a JSON response body including a token that can be
used on subsequent requests:

.. code-block:: json

   {"success":true,"token":"f3c0946fb05aae4ad50897e9060ab4e8"}

The token expires after the time set in the
:ref:`Token lifetime <extension-conf-properties-rest>` setting. Store it safely:
only a hash of the token is saved in TYPO3, so it can't be retrieved again.

.. _implementing-rest-authentication-bearer-authentication:

Authenticating a request with a bearer token
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

You supply the `bearer` token using the `Authorization` HTTP header in your
request:

.. code-block:: bash

   curl -XPOST \
        -H 'Authorization: bearer f3c0946fb05aae4ad50897e9060ab4e8' \
        -v 'https://example.org/rest/pages/testPage' \
        -d '{"data":{"title":"Test Name","pid":"siteRootPage"}}'

.. _implementing-rest-body:

Request Body
============

The request body is a JSON object with these properties:

**data**
   The record data. See: :ref:`implementing-data`

**metaData**
   *(Optional)* Metadata for the request. See: :ref:`userts-accessing-metadata`

**table**, **remoteId**, **language**, **workspace**
   *(Optional)* Can be supplied here if they are not a part of the URL.

.. code-block:: json

   {
      "data": {
         "title": "Test Name",
         "pid": "siteRootPage"
      },
      "metaData": {
         "market": "Norway"
      }
   }

.. _implementing-rest-methods:

HTTP Methods
============

.. _implementing-rest-methods-post:

POST
----

Create a record.

.. _implementing-rest-methods-put:

PUT
---

Update a record.

.. _implementing-rest-methods-patch:

PATCH
-----

Update a record if it exists, otherwise create it.

.. _implementing-rest-methods-delete:

DELETE
------

Delete a record.

.. code-block:: bash

   curl -XDELETE \
        -H 'Authorization: bearer f3c0946fb05aae4ad50897e9060ab4e8' \
        -v 'https://example.org/rest/pages/testPage'

.. _implementing-rest-responses:

Responses
=========

All responses are JSON objects. The property `success` tells you if the request
was successful, and `message` contains a description:

.. code-block:: json

   {
      "success": false,
      "message": "The remote ID \"testPage\" already exists. (1635780292790)"
   }

.. _implementing-rest-responses-status:

HTTP Status Codes
-----------------

**200**
   The request was successful. This also applies if the operation was
   :ref:`deferred <what-it-does-track-relations-and-defer>` or skipped because it
   is identical to the previous one.
**207**
   One or more operations in a batch request failed. See
   :ref:`implementing-rest-responses-batch`.
**400**
   The request contained no data or invalid data, e.g. because the body isn't
   valid JSON or the language doesn't exist, or TYPO3 couldn't save the record.
**401**
   Authentication failed, or the bearer token is missing, invalid, or has
   expired.
**404**
   The remote ID doesn't exist, e.g. when updating or deleting a record.
**405**
   The HTTP method is not supported.
**409**
   There was a conflict, e.g. because the remote ID already exists when creating
   a record, or because the data contains a field that doesn't exist.
**500**
   An unexpected error occurred. The details are written to the TYPO3 log. If
   TYPO3 is running in Development context, `message` contains the error and
   `trace` the stack trace.

.. _implementing-rest-responses-batch:

Failed Operations in Batch Requests
-----------------------------------

If one or more operations in a :ref:`batch request <implementing-data-batch>`
fail, the others are still completed. The response has the status code 207 and
the result of each operation, by table, remote ID, language, and workspace:

.. code-block:: json

   {
      "success": false,
      "message": "1 operations failed while 1 operations completed successfully.",
      "statuses": {
         "pages": {
            "Page-1": {
               "": {
                  "": {
                     "success": true
                  }
               }
            },
            "Page-2": {
               "": {
                  "": {
                     "success": false,
                     "code": 409,
                     "message": "The remote ID \"Page-2\" already exists. (1635780292790)"
                  }
               }
            }
         }
      },
      "total": 2,
      "successful": 1,
      "unsuccessful": 1
   }

.. _implementing-rest-headers:

Optional HTTP Headers
=====================

.. confval:: Interest-Disable-Reference-Index

   :Required: false
   :Type: Boolean

   Disable updating the reference index during the request. This has a positive
   performance impact. You can (and should) reindex the reference index manually
   afterwards.
