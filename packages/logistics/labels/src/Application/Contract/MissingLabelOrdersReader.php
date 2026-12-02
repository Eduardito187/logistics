<?php

declare(strict_types=1);

namespace Logistics\Labels\Application\Contract;

/**
 * Lee los pedidos ACTIVOS que ya están autorizados para despacho (en la ruta de un camión o con entrega en
 * curso) pero NO tienen ninguna etiqueta emitida. Es la fuente del barrido regularizador (red de seguridad
 * horaria): el reactor emite al entrar a la ruta en tiempo real, y este barrido recupera lo que se escape
 * (un reactor que falló, pedidos autorizados antes de existir el reactor, etc.).
 */
interface MissingLabelOrdersReader
{
    /**
     * Referencias de pedido (order_reference, o external_id si falta) autorizadas y SIN etiquetas.
     *
     * @param  int          $limit tope de pedidos a devolver; 0 = sin tope
     * @return list<string>
     */
    public function ordersNeedingLabels(int $limit): array;
}
