using System.Linq;
using UnityEngine;

/// <summary>Works out how many customers are waiting and who should be served next.</summary>
public class SlowQueue : MonoBehaviour
{
    public int WaitingCount { get; private set; }
    public LabCustomer Next { get; private set; }

    private void Update()
    {
        LabCustomer[] all = FindObjectsByType<LabCustomer>(FindObjectsSortMode.None);
        WaitingCount = all.Count(c => c.IsWaiting);
        Next = all.Where(c => c.IsWaiting).OrderBy(c => c.patience).FirstOrDefault();
        if (Next != null) Debug.Log("Serve next: " + Next.name + " (" + Next.patience + " s left)");
    }
}
