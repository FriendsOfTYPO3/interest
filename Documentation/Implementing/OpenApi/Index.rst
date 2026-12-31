.. include:: ../../Includes.txt

.. _implementing-openapi:

=======
OpenAPI
=======

.. versionadded:: 4.4

The :ref:`REST API <implementing-rest>` can describe itself in the
`OpenAPI <https://www.openapis.org/>`__ format. The description contains the
tables and fields in your TYPO3 installation, including those added by
extensions. You can use it to:

* See which tables and fields are available, and what kind of values they
  contain.
* Try out requests in a tool like Postman or Swagger UI.
* Generate a client for your programming language.

..  contents::
    :local:
    :depth: 2

.. _implementing-openapi-request:

Getting the Description
=======================

Make a `GET` request to `openapi.json`. You must be
:ref:`authenticated <implementing-rest-authentication>`. This example saves the
description to a file:

.. code-block:: bash

   curl "https://example.com/rest/openapi.json" \
        -H "Authorization: Bearer 0123456789abcdef0123456789abcdef" \
        -o openapi.json

The description uses OpenAPI version 3.1. Make sure that your tool supports it.

.. _implementing-openapi-postman:

Importing It Into Postman
=========================

#. Save the description to a file, as shown above. Postman can't import it
   directly from the URL, because the request must be authenticated.
#. Import the file into Postman and choose to create a collection.
#. Add your credentials or token to the authorization settings of the
   collection.

.. _implementing-openapi-swagger-ui:

Viewing It in Swagger UI
========================

Save the description to a file, as shown above, and start Swagger UI using
Docker in the same folder:

.. code-block:: bash

   docker run -p 8080:8080 \
        -e SWAGGER_JSON=/api/openapi.json \
        -v "$(pwd):/api" \
        docker.swagger.io/swaggerapi/swagger-ui

Open `http://localhost:8080` in your browser. You can read the description, but
your browser will usually block requests to the API, because it is on another
domain.

.. _implementing-openapi-contents:

What the Description Contains
=============================

The description only includes the tables and fields that the authenticated
backend user has permission to edit. If you use it to generate a client,
authenticate as the user that will be sending the requests.

* **Relation fields** contain remote IDs. The description tells which tables they
  can refer to.
* **Fields with a list of options** include them as examples. There might be more
  options, as they can also be added by TSconfig or PHP code.
* **Files** (`sys_file`) have the additional fields `name`, `fileData`, and
  `url`. See :ref:`implementing-files`.
* **The language field** is left out, because the language is a part of the
  request.

It doesn't include changes made by your
:ref:`UserTS configuration <userts>` or event listeners.

The description is generated for each request. Get it again when you have
installed or updated an extension, or changed the user's permissions.
