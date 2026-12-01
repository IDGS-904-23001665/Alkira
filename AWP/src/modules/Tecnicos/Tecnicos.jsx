import {
  useCallback,
  useEffect,
  useMemo,
  useState,
} from 'react'

import { apiTecnicos } from '../../services/tecnicos.js'
import '../modulo6/Mantenimiento.css'

const FORMULARIO_INICIAL = {
  nombres: '',
  apellidos: '',
  correo: '',
  telefono: '',
  contrasena: '',
}

const ESTADOS_ORDEN = {
  asignada: 'Asignada',
  aceptada: 'Aceptada',
  en_proceso: 'En proceso',
  completada: 'Completada',
  cancelada: 'Cancelada',
}

const ESTADOS_TICKET = {
  abierto: 'Abierto',
  asignado: 'Asignado',
  en_proceso: 'En proceso',
  pendiente_revision: 'En evaluación',
  cerrado: 'Cerrado',
  cancelado: 'Cancelado',
}

function estaActivo(tecnico) {
  return (
    Number(tecnico.activo) === 1 &&
    tecnico.estado === 'activo'
  )
}

function obtenerEstado(tecnico) {
  if (tecnico.estado === 'bloqueado') {
    return 'bloqueado'
  }

  return estaActivo(tecnico)
    ? 'activo'
    : 'inactivo'
}

function fechaLegible(valor) {
  if (!valor) return 'Sin programar'

  return String(valor)
    .replace('T', ' ')
    .slice(0, 16)
}

function EstadoTecnico({ tecnico }) {
  const estado = obtenerEstado(tecnico)

  const clases = {
    activo: 'estado-cerrado',
    inactivo: '',
    bloqueado: 'estado-en_proceso',
  }

  const etiquetas = {
    activo: 'Activo',
    inactivo: 'Inactivo',
    bloqueado: 'Bloqueado',
  }

  return (
    <span
      className={`alkira-mant-estado ${clases[estado]}`}
    >
      {etiquetas[estado]}
    </span>
  )
}

function Modal({
  titulo,
  descripcion,
  onCerrar,
  ocupado = false,
  children,
}) {
  useEffect(() => {
    function manejarTecla(evento) {
      if (evento.key === 'Escape' && !ocupado) {
        onCerrar()
      }
    }

    document.addEventListener(
      'keydown',
      manejarTecla
    )

    return () =>
      document.removeEventListener(
        'keydown',
        manejarTecla
      )
  }, [onCerrar, ocupado])

  return (
    <div
      className="alkira-mant-modal-fondo"
      onMouseDown={(evento) => {
        if (
          evento.target === evento.currentTarget &&
          !ocupado
        ) {
          onCerrar()
        }
      }}
    >
      <section
        className="alkira-mant-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="titulo-modal-tecnico"
      >
        <div className="alkira-mant-modal-cabecera">
          <div>
            <h2 id="titulo-modal-tecnico">
              {titulo}
            </h2>

            <p>{descripcion}</p>
          </div>

          <button
            type="button"
            className="btn-close"
            aria-label="Cerrar"
            onClick={onCerrar}
            disabled={ocupado}
          />
        </div>

        {children}
      </section>
    </div>
  )
}

export default function Tecnicos({
  onCambiarSeccion,
}) {
  const [tecnicos, setTecnicos] = useState([])
  const [busqueda, setBusqueda] = useState('')
  const [filtro, setFiltro] = useState('todos')

  const [cargando, setCargando] = useState(true)
  const [guardando, setGuardando] = useState(false)

  const [mensaje, setMensaje] = useState('')
  const [error, setError] = useState('')
  const [errorModal, setErrorModal] = useState('')

  const [modal, setModal] = useState(null)
  const [seleccionado, setSeleccionado] = useState(null)
  const [detalle, setDetalle] = useState(null)
  const [cargandoDetalle, setCargandoDetalle] =
    useState(false)

  const [formulario, setFormulario] = useState({
    ...FORMULARIO_INICIAL,
  })

  // Consulta los técnicos registrados en MySQL.
  const cargar = useCallback(async () => {
    setCargando(true)
    setError('')

    try {
      const respuesta = await apiTecnicos.listar()

      setTecnicos(respuesta.tecnicos || [])
    } catch (errorSolicitud) {
      setError(errorSolicitud.message)
    } finally {
      setCargando(false)
    }
  }, [])

  useEffect(() => {
    cargar()
  }, [cargar])

  // Indicadores del módulo.
  const resumen = useMemo(
    () => ({
      total: tecnicos.length,

      activos: tecnicos.filter(estaActivo).length,

      inactivos: tecnicos.filter(
        (tecnico) => !estaActivo(tecnico)
      ).length,

      pendientes: tecnicos.reduce(
        (total, tecnico) =>
          total + Number(tecnico.ordenesPendientes || 0),
        0
      ),
    }),
    [tecnicos]
  )

  // Buscador y filtro de estados.
  const listaFiltrada = useMemo(() => {
    const texto = busqueda
      .trim()
      .toLocaleLowerCase('es')

    return tecnicos.filter((tecnico) => {
      const coincideEstado =
        filtro === 'todos' ||
        obtenerEstado(tecnico) === filtro

      const contenido = [
        tecnico.nombreTecnico,
        tecnico.correo,
        tecnico.telefono,
        tecnico.idTecnico,
      ]
        .filter(Boolean)
        .join(' ')
        .toLocaleLowerCase('es')

      return (
        coincideEstado &&
        (!texto || contenido.includes(texto))
      )
    })
  }, [tecnicos, busqueda, filtro])

  function cambiarCampo(campo, valor) {
    setFormulario((actual) => ({
      ...actual,
      [campo]: valor,
    }))
  }

  function abrirNuevo() {
    setSeleccionado(null)
    setFormulario({ ...FORMULARIO_INICIAL })
    setErrorModal('')
    setMensaje('')
    setModal('formulario')
  }

  function abrirEdicion(tecnico) {
    setSeleccionado(tecnico)

    setFormulario({
      nombres: tecnico.nombres,
      apellidos: tecnico.apellidos,
      correo: tecnico.correo,
      telefono: tecnico.telefono || '',
      contrasena: '',
    })

    setErrorModal('')
    setMensaje('')
    setModal('formulario')
  }

  async function abrirDetalle(tecnico) {
    setSeleccionado(tecnico)
    setDetalle(null)
    setErrorModal('')
    setCargandoDetalle(true)
    setModal('detalle')

    try {
      const respuesta = await apiTecnicos.buscar(
        tecnico.idTecnico
      )

      setDetalle(respuesta.tecnico)
    } catch (errorSolicitud) {
      setErrorModal(errorSolicitud.message)
    } finally {
      setCargandoDetalle(false)
    }
  }

  function cerrarModal() {
    if (guardando || cargandoDetalle) return

    setModal(null)
    setSeleccionado(null)
    setDetalle(null)
    setErrorModal('')
    setFormulario({ ...FORMULARIO_INICIAL })
  }

  // Crear o actualizar un técnico.
  async function guardarTecnico(evento) {
    evento.preventDefault()

    if (guardando) return

    setGuardando(true)
    setErrorModal('')
    setMensaje('')

    const datos = {
      nombres: formulario.nombres.trim(),
      apellidos: formulario.apellidos.trim(),
      correo: formulario.correo.trim(),
      telefono: formulario.telefono.trim(),
      contrasena: formulario.contrasena,
    }

    try {
      const respuesta = seleccionado
        ? await apiTecnicos.actualizar(
            seleccionado.idTecnico,
            datos
          )
        : await apiTecnicos.crear(datos)

      setMensaje(respuesta.mensaje)
      setModal(null)
      setSeleccionado(null)
      setFormulario({ ...FORMULARIO_INICIAL })

      await cargar()
    } catch (errorSolicitud) {
      setErrorModal(errorSolicitud.message)
    } finally {
      setGuardando(false)
    }
  }

  function abrirCambioEstado(tecnico) {
    setSeleccionado(tecnico)
    setErrorModal('')
    setMensaje('')
    setModal('estado')
  }

  // Baja lógica o reactivación.
  async function confirmarEstado() {
    if (!seleccionado || guardando) return

    setGuardando(true)
    setErrorModal('')

    try {
      const respuesta = estaActivo(seleccionado)
        ? await apiTecnicos.desactivar(
            seleccionado.idTecnico
          )
        : await apiTecnicos.reactivar(
            seleccionado.idTecnico
          )

      setMensaje(respuesta.mensaje)
      setModal(null)
      setSeleccionado(null)

      await cargar()
    } catch (errorSolicitud) {
      setErrorModal(errorSolicitud.message)
    } finally {
      setGuardando(false)
    }
  }

  return (
    <main className="alkira-mant">
      <div className="alkira-mant-titulo">
        <div>
          <h1>Gestión de técnicos</h1>

          <p>
            Administra el personal de mantenimiento
            y consulta sus órdenes de trabajo.
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <button
            type="button"
            className="btn btn-outline-primary"
            onClick={cargar}
            disabled={cargando || guardando}
          >
            {cargando ? 'Actualizando…' : 'Actualizar'}
          </button>

          <button
            type="button"
            className="btn btn-primary"
            onClick={abrirNuevo}
            disabled={guardando}
          >
            + Nuevo técnico
          </button>
        </div>
      </div>

      {/* Indicadores */}
      <div
        className="alkira-mant-indicadores"
        aria-label="Resumen de técnicos"
      >
        <div>
          <span>Total de técnicos</span>
          <strong>{resumen.total}</strong>
        </div>

        <div>
          <span>Técnicos activos</span>
          <strong>{resumen.activos}</strong>
        </div>

        <div>
          <span>Técnicos no activos</span>
          <strong>{resumen.inactivos}</strong>
        </div>

        <div>
          <span>Órdenes pendientes</span>
          <strong>{resumen.pendientes}</strong>
        </div>
      </div>

      {mensaje && (
        <div
          className="alert alert-success"
          role="status"
        >
          {mensaje}
        </div>
      )}

      {error && (
        <div
          className="alert alert-danger"
          role="alert"
        >
          {error}
        </div>
      )}

      {/* Panel de técnicos */}
      <section className="alkira-mant-panel">
        <div className="alkira-mant-herramientas">
          <label className="alkira-mant-busqueda">
            <span>Buscar técnico</span>

            <input
              className="form-control"
              value={busqueda}
              onChange={(evento) =>
                setBusqueda(evento.target.value)
              }
              placeholder="Nombre, correo o teléfono..."
            />
          </label>

          <label>
            <span>Estado</span>

            <select
              className="form-select"
              value={filtro}
              onChange={(evento) =>
                setFiltro(evento.target.value)
              }
            >
              <option value="todos">Todos</option>
              <option value="activo">Activos</option>
              <option value="inactivo">Inactivos</option>
              <option value="bloqueado">Bloqueados</option>
            </select>
          </label>

          <button
            type="button"
            className="btn btn-outline-primary"
            onClick={() =>
              onCambiarSeccion('mantenimiento')
            }
          >
            Ir a mantenimiento
          </button>
        </div>

        {cargando ? (
          <p className="alkira-mant-vacio">
            Cargando técnicos…
          </p>
        ) : listaFiltrada.length === 0 ? (
          <p className="alkira-mant-vacio">
            No hay técnicos que coincidan
            con los filtros.
          </p>
        ) : (
          <div className="alkira-mant-tabla">
            <table className="table table-hover align-middle mb-0">
              <thead>
                <tr>
                  <th>Técnico</th>
                  <th>Teléfono</th>
                  <th>Estado</th>
                  <th>Pendientes</th>
                  <th>Completadas</th>
                  <th>Acciones</th>
                </tr>
              </thead>

              <tbody>
                {listaFiltrada.map((tecnico) => (
                  <tr key={tecnico.idTecnico}>
                    <td>
                      <strong>
                        {tecnico.nombreTecnico}
                      </strong>

                      <small>{tecnico.correo}</small>

                      <small>
                        ID: {tecnico.idTecnico}
                      </small>
                    </td>

                    <td>{tecnico.telefono || '—'}</td>

                    <td>
                      <EstadoTecnico tecnico={tecnico} />
                    </td>

                    <td>
                      {Number(tecnico.ordenesPendientes)}
                    </td>

                    <td>
                      {Number(tecnico.ordenesCompletadas)}
                    </td>

                    <td>
                      <div className="d-flex flex-wrap gap-2">
                        <button
                          type="button"
                          className="btn btn-outline-primary btn-sm"
                          onClick={() =>
                            abrirDetalle(tecnico)
                          }
                          disabled={guardando}
                        >
                          Ver órdenes
                        </button>

                        <button
                          type="button"
                          className="btn btn-primary btn-sm"
                          onClick={() =>
                            abrirEdicion(tecnico)
                          }
                          disabled={
                            guardando ||
                            tecnico.estado === 'bloqueado'
                          }
                        >
                          Editar
                        </button>

                        {tecnico.estado !== 'bloqueado' && (
                          <button
                            type="button"
                            className={
                              estaActivo(tecnico)
                                ? 'btn btn-outline-danger btn-sm'
                                : 'btn btn-outline-success btn-sm'
                            }
                            onClick={() =>
                              abrirCambioEstado(tecnico)
                            }
                            disabled={guardando}
                          >
                            {estaActivo(tecnico)
                              ? 'Desactivar'
                              : 'Reactivar'}
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      {/* Modal de registro y edición */}
      {modal === 'formulario' && (
        <Modal
          titulo={
            seleccionado
              ? 'Editar técnico'
              : 'Registrar técnico'
          }
          descripcion="Información personal y datos de acceso."
          onCerrar={cerrarModal}
          ocupado={guardando}
        >
          <form
            className="alkira-mant-formulario"
            onSubmit={guardarTecnico}
          >
            {errorModal && (
              <div
                className="alert alert-danger mb-0"
                role="alert"
              >
                {errorModal}
              </div>
            )}

            <label>
              <span>Nombres</span>

              <input
                className="form-control"
                required
                maxLength={100}
                value={formulario.nombres}
                onChange={(evento) =>
                  cambiarCampo(
                    'nombres',
                    evento.target.value
                  )
                }
                placeholder="Nombres del técnico"
              />
            </label>

            <label>
              <span>Apellidos</span>

              <input
                className="form-control"
                required
                maxLength={120}
                value={formulario.apellidos}
                onChange={(evento) =>
                  cambiarCampo(
                    'apellidos',
                    evento.target.value
                  )
                }
                placeholder="Apellidos del técnico"
              />
            </label>

            <label>
              <span>Correo electrónico</span>

              <input
                type="email"
                className="form-control"
                required
                maxLength={150}
                value={formulario.correo}
                onChange={(evento) =>
                  cambiarCampo(
                    'correo',
                    evento.target.value
                  )
                }
                placeholder="tecnico@correo.com"
              />
            </label>

            <label>
              <span>Teléfono</span>

              <input
                type="tel"
                className="form-control"
                maxLength={25}
                value={formulario.telefono}
                onChange={(evento) =>
                  cambiarCampo(
                    'telefono',
                    evento.target.value
                  )
                }
                placeholder="Número telefónico"
              />
            </label>

            <label>
              <span>Tipo de usuario</span>

              <input
                className="form-control"
                value="Técnico"
                disabled
              />
            </label>

            <label>
              <span>
                {seleccionado
                  ? 'Nueva contraseña (opcional)'
                  : 'Contraseña'}
              </span>

              <input
                type="password"
                className="form-control"
                autoComplete="new-password"
                required={!seleccionado}
                minLength={8}
                maxLength={72}
                value={formulario.contrasena}
                onChange={(evento) =>
                  cambiarCampo(
                    'contrasena',
                    evento.target.value
                  )
                }
                placeholder={
                  seleccionado
                    ? 'Dejar vacía para conservar'
                    : 'Mínimo 8 caracteres'
                }
              />
            </label>

            <p className="alkira-mant-nota">
              {seleccionado
                ? 'Los cambios conservarán las órdenes de trabajo y el historial del técnico.'
                : 'El técnico registrado estará disponible para recibir órdenes desde Mantenimiento.'}
            </p>

            <div className="alkira-mant-acciones">
              <button
                type="button"
                className="btn btn-outline-secondary"
                onClick={cerrarModal}
                disabled={guardando}
              >
                Cancelar
              </button>

              <button
                type="submit"
                className="btn btn-primary"
                disabled={guardando}
              >
                {guardando
                  ? 'Guardando…'
                  : 'Guardar técnico'}
              </button>
            </div>
          </form>
        </Modal>
      )}

      {/* Modal de detalle e historial */}
      {modal === 'detalle' && seleccionado && (
        <Modal
          titulo={seleccionado.nombreTecnico}
          descripcion="Información e historial de mantenimiento."
          onCerrar={cerrarModal}
          ocupado={cargandoDetalle}
        >
          <div className="alkira-mant-formulario">
            {errorModal && (
              <div
                className="alert alert-danger mb-0"
                role="alert"
              >
                {errorModal}
              </div>
            )}

            {cargandoDetalle ? (
              <p className="alkira-mant-vacio">
                Consultando órdenes de trabajo…
              </p>
            ) : detalle && (
              <>
                <div className="border rounded-3 p-3">
                  <div className="d-flex justify-content-between mb-3">
                    <strong>Datos del técnico</strong>
                    <EstadoTecnico tecnico={detalle} />
                  </div>

                  <p className="mb-2">
                    <strong>Correo: </strong>
                    {detalle.correo}
                  </p>

                  <p className="mb-2">
                    <strong>Teléfono: </strong>
                    {detalle.telefono || 'Sin registrar'}
                  </p>

                  <p className="mb-0">
                    <strong>Fecha de registro: </strong>
                    {fechaLegible(detalle.fechaRegistro)}
                  </p>
                </div>

                <div>
                  <h5 className="mb-3">
                    Órdenes de trabajo
                  </h5>

                  <p className="text-secondary small">
                    Total de órdenes: {
                      detalle.ordenes?.length || 0
                    }
                  </p>

                  {!detalle.ordenes?.length && (
                    <p className="alkira-mant-nota">
                      El técnico todavía no tiene
                      órdenes asignadas.
                    </p>
                  )}

                  {(detalle.ordenes || []).map(
                    (orden) => (
                      <div
                        className="border rounded-3 p-3 mb-3"
                        key={orden.idAsignacion}
                      >
                        <div className="d-flex justify-content-between gap-2 mb-2">
                          <strong>
                            Ticket #{orden.idTicket}
                          </strong>

                          <span
                            className={
                              'alkira-mant-estado ' +
                              (
                                orden.estadoOrden === 'completada'
                                  ? 'estado-cerrado'
                                  : orden.estadoOrden === 'en_proceso'
                                    ? 'estado-en_proceso'
                                    : ''
                              )
                            }
                          >
                            {
                              ESTADOS_ORDEN[orden.estadoOrden]
                              || orden.estadoOrden
                            }
                          </span>
                        </div>

                        <p className="mb-2">
                          {orden.titulo}
                        </p>

                        <p className="text-secondary small mb-2">
                          {orden.nombreInmueble || 'Sin inmueble'}
                          {' / '}
                          {orden.numeroUnidad || 'Área común'}
                        </p>

                        <p className="small mb-2">
                          {orden.descripcionOrden}
                        </p>

                        <p className="small mb-2">
                          <strong>Fecha de visita: </strong>
                          {fechaLegible(orden.fechaProgramada)}
                        </p>

                        <p className="small mb-0">
                          <strong>Estado del ticket: </strong>
                          {
                            ESTADOS_TICKET[orden.estadoTicket]
                            || orden.estadoTicket
                          }
                        </p>
                      </div>
                    )
                  )}
                </div>
              </>
            )}

            <div className="alkira-mant-acciones">
              <button
                type="button"
                className="btn btn-outline-secondary"
                onClick={cerrarModal}
                disabled={cargandoDetalle}
              >
                Cerrar
              </button>

              <button
                type="button"
                className="btn btn-primary"
                disabled={cargandoDetalle}
                onClick={() =>
                  onCambiarSeccion('mantenimiento')
                }
              >
                Ir a mantenimiento
              </button>
            </div>
          </div>
        </Modal>
      )}

      {/* Modal de confirmación de estado */}
      {modal === 'estado' && seleccionado && (
        <Modal
          titulo={
            estaActivo(seleccionado)
              ? 'Desactivar técnico'
              : 'Reactivar técnico'
          }
          descripcion={seleccionado.nombreTecnico}
          onCerrar={cerrarModal}
          ocupado={guardando}
        >
          <div className="alkira-mant-formulario">
            {errorModal && (
              <div
                className="alert alert-danger mb-0"
                role="alert"
              >
                {errorModal}
              </div>
            )}

            {estaActivo(seleccionado) ? (
              <>
                <p className="mb-0">
                  ¿Deseas desactivar a este técnico?
                  Ya no estará disponible para recibir
                  nuevas órdenes de trabajo.
                </p>

                {Number(seleccionado.ordenesPendientes) > 0 && (
                  <div className="alert alert-warning mb-0">
                    Este técnico tiene {
                      seleccionado.ordenesPendientes
                    } órdenes pendientes. Deben finalizarse
                    antes de desactivarlo.
                  </div>
                )}

                <p className="alkira-mant-nota">
                  Su historial de mantenimiento
                  permanecerá registrado.
                </p>
              </>
            ) : (
              <p className="mb-0">
                El técnico volverá a estar disponible
                para recibir nuevas órdenes de trabajo.
              </p>
            )}

            <div className="alkira-mant-acciones">
              <button
                type="button"
                className="btn btn-outline-secondary"
                onClick={cerrarModal}
                disabled={guardando}
              >
                Cancelar
              </button>

              <button
                type="button"
                className={
                  estaActivo(seleccionado)
                    ? 'btn btn-danger'
                    : 'btn btn-success'
                }
                onClick={confirmarEstado}
                disabled={
                  guardando ||
                  (
                    estaActivo(seleccionado) &&
                    Number(
                      seleccionado.ordenesPendientes
                    ) > 0
                  )
                }
              >
                {guardando
                  ? 'Procesando…'
                  : estaActivo(seleccionado)
                    ? 'Desactivar'
                    : 'Reactivar'}
              </button>
            </div>
          </div>
        </Modal>
      )}
    </main>
  )
}
