.. include:: ../../Includes.txt

.. _backend-module:

==============
Backend Module
==============

.. versionadded:: 4.4

The backend module :guilabel:`Content > Remote ID Mapping` shows which records
your remote IDs represent and what happens to the data you send to TYPO3.

..  contents::
    :local:
    :depth: 2

.. _backend-module-remote-ids:

Remote IDs
==========

Lists the remote IDs, the record each of them represents, and when they were
last mentioned in a request. Editors can use it to find out if their changes to
a record might be overwritten.

Remote IDs that were created in the TYPO3 backend are marked as "Created
manually" instead of showing when they were last mentioned. They are never
deleted by the :ref:`prune command <implementing-cli-prune>`.

.. _backend-module-waiting:

Waiting
=======

Lists records and relations that are
:ref:`waiting <what-it-does-track-relations-and-defer>` for a record that hasn't
been created. If something has been waiting for a long time, there might be a
mistake in the remote ID.

You can delete records that are waiting using the
:ref:`deferred operations command <implementing-cli-deferred>`.

.. _backend-module-errors:

Errors
======

Lists the most recent requests where at least one operation failed. This
includes requests :ref:`processed in the background
<implementing-rest-background>`. Other requests are only included if
:ref:`logging to the database <extension-conf>` is enabled.

.. _backend-module-access:

Access
======

Administrators have access to everything. Give a backend user group access to
the modules :guilabel:`Remote ID Mapping`, :guilabel:`Remote IDs`, and
:guilabel:`Waiting` to make them available for editors. Editors only see records
in tables they can list and on pages they have access to. In :guilabel:`Waiting`, records that
haven't been created are only checked by table, because they aren't on a page
yet. The errors are only available for administrators.
