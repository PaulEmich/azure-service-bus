<?php

namespace PaulEmich\AzureServiceBus\Exceptions;

use RuntimeException;

/**
 * Thrown when the Azure Service Bus REST API returns an error or behaves
 * unexpectedly.
 */
class ServiceBusException extends RuntimeException {}
