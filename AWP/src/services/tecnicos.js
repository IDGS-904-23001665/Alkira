async function solicitarTecnicos(ruta = '', opciones = {}) {
  let respuesta

  try {
    respuesta = await fetch(
      `/api/administracion/tecnicos${ruta}`,
      {
        ...opciones,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-Alkira-Web': '1',
          ...(opciones.body
            ? { 'Content-Type': 'application/json' }
            : {}),
          ...opciones.headers,
        },
      }
    )
  } catch {
    throw new Error(
      'No fue posible conectarse a la API de ALKIRA.'
    )
  }

  const datos = await respuesta.json().catch(() => ({}))

  if (!respuesta.ok) {
    const error = new Error(
      datos.mensaje || `Error HTTP ${respuesta.status}`
    )

    error.codigo = respuesta.status

    throw error
  }

  return datos
}

export const apiTecnicos = {
  listar: () =>
    solicitarTecnicos(),

  buscar: (idTecnico) =>
    solicitarTecnicos(
      `/${encodeURIComponent(idTecnico)}`
    ),

  crear: (datos) =>
    solicitarTecnicos('', {
      method: 'POST',
      body: JSON.stringify(datos),
    }),

  actualizar: (idTecnico, datos) =>
    solicitarTecnicos(
      `/${encodeURIComponent(idTecnico)}`,
      {
        method: 'PUT',
        body: JSON.stringify(datos),
      }
    ),

  desactivar: (idTecnico) =>
    solicitarTecnicos(
      `/${encodeURIComponent(idTecnico)}`,
      {
        method: 'DELETE',
      }
    ),

  reactivar: (idTecnico) =>
    solicitarTecnicos(
      `/${encodeURIComponent(idTecnico)}/reactivar`,
      {
        method: 'PATCH',
      }
    ),
}
