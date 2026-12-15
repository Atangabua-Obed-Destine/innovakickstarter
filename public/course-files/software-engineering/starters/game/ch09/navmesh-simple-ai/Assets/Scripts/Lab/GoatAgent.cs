using Lab.Logic;
using UnityEngine;
using UnityEngine.AI;

// The goat's body: it measures, moves and reports. The DECISIONS live in GoatBrain
// (plain C#, tested with dotnet test). Keep this script thin.
[RequireComponent(typeof(NavMeshAgent))]
public class GoatAgent : MonoBehaviour
{
    [SerializeField] Transform player;
    [SerializeField] Transform[] patrolPoints;
    [SerializeField] float seeDistance = 6f;
    [SerializeField] float loseDistance = 10f;
    [SerializeField] float patrolSpeed = 1.5f;
    [SerializeField] float chaseSpeed = 4f;

    NavMeshAgent agent;
    GoatBrain brain;
    int waypoint;   // the patrol point we are walking to

    void Awake()
    {
        agent = GetComponent<NavMeshAgent>();
        brain = new GoatBrain(seeDistance, loseDistance);
        brain.Changed += OnStateChanged;
    }

    void Start()
    {
        // Find the player ONCE here if the slot is empty. Never search for objects in Update.
        if (player == null)
        {
            GameObject found = GameObject.FindWithTag("Player");
            if (found != null) player = found.transform;
        }
        if (player == null || patrolPoints == null || patrolPoints.Length == 0)
        {
            Debug.LogError("GoatAgent: set the Player and at least one patrol point.", this);
            enabled = false;
            return;
        }
        agent.speed = patrolSpeed;
        GoToWaypoint(waypoint);
    }

    void OnDestroy()
    {
        if (brain != null) brain.Changed -= OnStateChanged;
    }

    void Update()
    {
        float distance = Vector3.Distance(transform.position, player.position);

        // "Arrived" = the path is ready AND we are within the agent's stopping distance.
        bool arrived = !agent.pathPending && agent.remainingDistance <= agent.stoppingDistance;

        // TODO 1: ask the brain what to do: pass the distance and whether we arrived.
        GoatState state = brain.State;

        // TODO 2: act on the answer:
        //   Chase:  head for the player's CURRENT position (the player moves, so update it).
        //   Patrol: once arrived, pick the next waypoint with GoatBrain.NextWaypoint and go there.
        //   Return: nothing here: OnStateChanged already sent the goat back to its route.
    }

    void OnStateChanged(GoatState from, GoatState to)
    {
        Debug.Log($"Goat: {from} -> {to}");

        // TODO 3: chase fast (chaseSpeed); patrol and return slowly (patrolSpeed): set agent.speed.
        //         When the new state is Return, send the goat back to its current waypoint.
    }

    void GoToWaypoint(int index)
    {
        agent.SetDestination(patrolPoints[index].position);
    }

    // Draw the see and lose circles in the Scene view, so you can tune them.
    void OnDrawGizmosSelected()
    {
        Gizmos.color = Color.yellow;
        Gizmos.DrawWireSphere(transform.position, seeDistance);
        Gizmos.color = Color.red;
        Gizmos.DrawWireSphere(transform.position, loseDistance);
    }
}
