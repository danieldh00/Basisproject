<?php

namespace App\Domains\ShoppingList;

use RuntimeException;

/** The list app could not be reached or refused the request; the message is for the owner (Dutch). */
final class ShoppingListUnavailable extends RuntimeException {}
